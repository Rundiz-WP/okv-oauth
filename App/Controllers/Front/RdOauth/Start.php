<?php
/**
 * Custom OAuth authorization start page.
 *
 * Sets the browser-bound OAuth state cookie before redirecting to the provider.
 *
 * @package okv-oauth
 * @since 1.7.9
 * @license http://opensource.org/licenses/MIT MIT
 */


namespace OKVOauth\App\Controllers\Front\RdOauth;


if (!defined('ABSPATH')) {
    exit();
}


if (!class_exists('\\OKVOauth\\App\\Controllers\\Front\\RdOauth\\Start')) {
    /**
     * Front /rd-oauth?rdoauth_subpage=start page class.
     */
    class Start
    {


        /**
         * Initialize OAuth state and redirect to the selected provider's authorization URL.
         *
         * @global array $okv_oauth_options
         */
        public function indexAction()
        {
            $RundizOauth = new \OKVOauth\App\Libraries\RundizOauth();
            $RundizOauth->init();
            if (0 === $RundizOauth->loginMethod) {
                // if login method is using wp only.
                exit;
            }

            global $okv_oauth_options;

            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            $providerKey = (isset($_GET['rdoauth']) && is_string($_GET['rdoauth']) ? sanitize_text_field(wp_unslash($_GET['rdoauth'])) : '');
            $flow = (isset($_GET['rdoauth_flow']) && is_string($_GET['rdoauth_flow']) ? sanitize_text_field(wp_unslash($_GET['rdoauth_flow'])) : 'login');
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            if ('register' === $flow && !$RundizOauth->isRegistrationAllowed()) {
                // if the site does not allow new user registration. go to register page that will be display the error message.
                unset($RundizOauth);
                wp_safe_redirect(home_url('rd-oauth?rdoauth_subpage=register'));
                exit;
            }
            unset($RundizOauth);

            if ('' !== $providerKey && is_array($okv_oauth_options)) {
                $OAuthProviders = new \OKVOauth\App\Libraries\OAuthProviders();
                $enabledClasses = $OAuthProviders->getClasses($okv_oauth_options);
                unset($OAuthProviders);

                if (is_array($enabledClasses) && isset($enabledClasses[$providerKey]) && is_object($enabledClasses[$providerKey])) {
                    if ('register' === $flow) {
                        $redirectUri = home_url('rd-oauth?rdoauth_subpage=register&rdoauth=' . $providerKey);
                    } else {
                        $redirectUri = home_url('rd-oauth?rdoauth=' . $providerKey);
                    }

                    /* @var $OAuthProvider \OKVOauth\App\Libraries\MyOauth\Interfaces\MyOAuthInterface */
                    $OAuthProvider = $enabledClasses[$providerKey];
                    $authUrl = $OAuthProvider->getAuthUrl($redirectUri);
                    unset($OAuthProvider, $enabledClasses, $redirectUri);

                    if ('' !== $authUrl) {
                        \OKVOauth\App\Libraries\OAuthState::redirectToProvider($authUrl);
                    }
                }
                unset($enabledClasses);
            }

            wp_safe_redirect(wp_login_url());
            exit;
        }// indexAction


    }// Start
}
