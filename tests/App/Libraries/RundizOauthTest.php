<?php
/**
 * @package okv-oauth
 * @since 1.7.9
 */


namespace OKVOauth\Tests\App\Libraries;


use PHPUnit\Framework\TestCase;


class RundizOauthTest extends TestCase
{


    /**
     * Original `users_can_register` option value.
     *
     * @var mixed
     */
    private $originalUsersCanRegister;


    protected function setUp(): void
    {
        parent::setUp();
        $this->originalUsersCanRegister = get_option('users_can_register');
    }


    protected function tearDown(): void
    {
        update_option('users_can_register', $this->originalUsersCanRegister);
        parent::tearDown();
    }


    public function testIsRegistrationAllowed()
    {
        if (is_multisite()) {
            $this->markTestSkipped('This test is for single site only.');
        }

        $RundizOauth = new \OKVOauth\App\Libraries\RundizOauth();

        update_option('users_can_register', 0);
        $this->assertFalse($RundizOauth->isRegistrationAllowed());

        update_option('users_can_register', 1);
        $this->assertTrue($RundizOauth->isRegistrationAllowed());
    }


    public function testValidateRegistrationRunsRegistrationErrorsFilter()
    {
        if (is_multisite()) {
            $this->markTestSkipped('This test is for single site only.');
        }

        $Register = new class () extends \OKVOauth\App\Controllers\Front\RdOauth\Register {
            public function callValidateRegistration($email)
            {
                return $this->validateRegistration($email);
            }
        };

        $result = $Register->callValidateRegistration('okv-oauth-test@example.com');
        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('', $result->get_error_code());

        $blockRegistration = function ($errors) {
            $errors->add('okv_oauth_test_blocked', 'Blocked by other plugin.');
            return $errors;
        };
        add_filter('registration_errors', $blockRegistration);
        $result = $Register->callValidateRegistration('okv-oauth-test@example.com');
        remove_filter('registration_errors', $blockRegistration);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('okv_oauth_test_blocked', $result->get_error_code());
    }


}
