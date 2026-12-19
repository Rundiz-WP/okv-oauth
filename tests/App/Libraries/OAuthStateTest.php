<?php
/**
 * @package okv-oauth
 * @since 1.7.9
 */


namespace OKVOauth\Tests\App\Libraries;


use OKVOauth\App\Libraries\MyOauth\Facebook;
use OKVOauth\App\Libraries\MyOauth\Google;
use OKVOauth\App\Libraries\MyOauth\Line;
use OKVOauth\App\Libraries\OAuthState;
use PHPUnit\Framework\TestCase;
use Yoast\PHPUnitPolyfills\Polyfills\AssertIsType;


class OAuthStateTest extends TestCase
{


    use AssertIsType;


    /**
     * Original options backup.
     *
     * @var mixed
     */
    private $originalOptions;


    protected function setUp(): void
    {
        parent::setUp();
        $this->originalOptions = get_option('okv_oauth_options');
        OAuthState::resetRequestCache();
        unset($_COOKIE[OAuthState::COOKIE_NAME], $_GET['code'], $_GET['state'], $_REQUEST['code'], $_REQUEST['state']);
    }


    protected function tearDown(): void
    {
        OAuthState::resetRequestCache();
        unset($_COOKIE[OAuthState::COOKIE_NAME], $_GET['code'], $_GET['state'], $_REQUEST['code'], $_REQUEST['state']);
        if (false === $this->originalOptions) {
            delete_option('okv_oauth_options');
        } else {
            update_option('okv_oauth_options', $this->originalOptions, false);
        }
        parent::tearDown();
    }


    public function testGenerateCodeChallengeMatchesRfc7636Vector()
    {
        // RFC 7636 Appendix B test vector.
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $expectedChallenge = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

        $this->assertSame($expectedChallenge, OAuthState::generateCodeChallenge($verifier));
    }


    public function testCreateAndVerifyAndConsumeIsSingleUse()
    {
        $browserToken = OAuthState::generateRandomToken(32);
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $redirectUri = home_url('rd-oauth?rdoauth=google');

        $created = OAuthState::create('google', $redirectUri);
        $this->assertIsArray($created);
        $this->assertNotEmpty($created['state']);
        $this->assertNotEmpty($created['code_verifier']);
        $this->assertSame('S256', $created['code_challenge_method']);
        $this->assertSame(
            OAuthState::generateCodeChallenge($created['code_verifier']),
            $created['code_challenge']
        );

        // Simulate callback in the same browser with the same cookie.
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $verified = OAuthState::verifyAndConsume($created['state'], 'google', $redirectUri);
        $this->assertIsArray($verified);
        $this->assertSame($created['code_verifier'], $verified['code_verifier']);

        // Replay must fail because the state was consumed on first use.
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $replayed = OAuthState::verifyAndConsume($created['state'], 'google', $redirectUri);
        $this->assertFalse($replayed);
    }


    public function testVerifyRejectsMissingOrDifferentBrowserCookie()
    {
        $attackerCookie = OAuthState::generateRandomToken(32);
        $victimCookie = OAuthState::generateRandomToken(32);
        $redirectUri = home_url('rd-oauth?rdoauth=google');

        $_COOKIE[OAuthState::COOKIE_NAME] = $attackerCookie;
        $created = OAuthState::create('google', $redirectUri);

        // Victim has no cookie at all (Login CSRF attempt).
        OAuthState::resetRequestCache();
        unset($_COOKIE[OAuthState::COOKIE_NAME]);
        $this->assertFalse(OAuthState::verifyAndConsume($created['state'], 'google', $redirectUri));

        // Victim has a different browser cookie.
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $victimCookie;
        $this->assertFalse(OAuthState::verifyAndConsume($created['state'], 'google', $redirectUri));

        // Attacker's original state was not disrupted by failed victim attempts and still validates for attacker only.
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $attackerCookie;
        $verified = OAuthState::verifyAndConsume($created['state'], 'google', $redirectUri);
        $this->assertIsArray($verified);
    }


    public function testVerifyRejectsCrossProviderAndCrossFlowReplay()
    {
        $browserToken = OAuthState::generateRandomToken(32);
        $loginRedirect = home_url('rd-oauth?rdoauth=google');
        $registerRedirect = home_url('rd-oauth?rdoauth_subpage=register&rdoauth=google');

        // Cross-provider attempt consumes the state and fails.
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $created1 = OAuthState::create('google', $loginRedirect);
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $this->assertFalse(OAuthState::verifyAndConsume($created1['state'], 'linenaver', $loginRedirect));

        // Cross-flow (login -> register) attempt consumes the state and fails.
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $created2 = OAuthState::create('google', $loginRedirect);
        OAuthState::resetRequestCache();
        $_COOKIE[OAuthState::COOKIE_NAME] = $browserToken;
        $this->assertFalse(OAuthState::verifyAndConsume($created2['state'], 'google', $registerRedirect));
    }


    public function testProvidersAuthUrlContainsRandomStateAndPkce()
    {
        update_option(
            'okv_oauth_options',
            [
                'login_method' => '1',
                'google_login_enable' => '1',
                'google_client_id' => 'test-google-id',
                'google_client_secret' => 'test-google-secret',
                'google_auth_param_other' => '&code_challenge=evil&code_challenge_method=plain&state=evil',
                'linenaver_login_enable' => '1',
                'linenaver_channel_id' => 'test-line-id',
                'linenaver_channel_secret' => 'test-line-secret',
                'linenaver_auth_param_other' => '&code_challenge=evil&code_challenge_method=plain&state=evil',
                'facebook_login_enable' => '1',
                'facebook_app_id' => 'test-fb-id',
                'facebook_app_secret' => 'test-fb-secret',
            ],
            false
        );

        $providers = [
            'google' => [new Google(), wp_create_nonce('google-login')],
            'linenaver' => [new Line(), wp_create_nonce('linenaver-login')],
            'facebook' => [new Facebook(), wp_create_nonce('facebook-login')],
        ];

        foreach ($providers as $providerKey => $item) {
            $providerObj = $item[0];
            $wpNonce = $item[1];
            $redirectUri = home_url('rd-oauth?rdoauth=' . $providerKey);

            $url1 = $providerObj->getAuthUrl($redirectUri);
            $url2 = $providerObj->getAuthUrl($redirectUri);

            parse_str((string) wp_parse_url($url1, PHP_URL_QUERY), $query1);
            parse_str((string) wp_parse_url($url2, PHP_URL_QUERY), $query2);

            $this->assertArrayHasKey('state', $query1);
            $this->assertArrayHasKey('code_challenge', $query1);
            $this->assertArrayHasKey('code_challenge_method', $query1);
            $this->assertSame('S256', $query1['code_challenge_method']);
            $this->assertNotSame('evil', $query1['code_challenge']);
            $this->assertNotSame('evil', $query1['state']);
            $this->assertNotSame($wpNonce, $query1['state']);
            $this->assertNotSame($query1['state'], $query2['state']);
        }
    }


    public function testProvidersRejectLoggedOutWpNonceStateLoginCsrf()
    {
        $providers = [
            'google' => [new Google(), wp_create_nonce('google-login')],
            'linenaver' => [new Line(), wp_create_nonce('linenaver-login')],
            'facebook' => [new Facebook(), wp_create_nonce('facebook-login')],
        ];

        foreach ($providers as $item) {
            $providerObj = $item[0];
            $wpNonce = $item[1];

            OAuthState::resetRequestCache();
            unset($_COOKIE[OAuthState::COOKIE_NAME]);
            $_GET['code'] = 'attacker-auth-code';
            $_GET['state'] = $wpNonce;

            $loginResult = $providerObj->wpLoginUseOAuth();
            $this->assertInstanceOf(\WP_Error::class, $loginResult);
            $this->assertSame('okv_oauth_invalid_state', $loginResult->get_error_code());

            $registerResult = $providerObj->wpRegisterUseOAuth();
            $this->assertInstanceOf(\WP_Error::class, $registerResult);
            $this->assertSame('okv_oauth_invalid_state', $registerResult->get_error_code());

            $checkEmailResult = $providerObj->wpCheckEmailNotExists();
            $this->assertInstanceOf(\WP_Error::class, $checkEmailResult);
            $this->assertSame('okv_oauth_invalid_state', $checkEmailResult->get_error_code());
        }
    }


}
