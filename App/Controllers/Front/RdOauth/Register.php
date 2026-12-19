<?php
/**
 * Custom OAuth register page.
 * 
 * @package okv-oauth
 * @license http://opensource.org/licenses/MIT MIT
 */


namespace OKVOauth\App\Controllers\Front\RdOauth;


if (!class_exists('\\OKVOauth\\App\\Controllers\\Front\\RdOauth\\Register')) {
    /**
     * Front /rd-oauth register page class.
     */
    class Register
    {


        /**
         * The index action for /rd-oauth?rdoauth_subpage=register URI.
         * 
         * @global \WP_Query $wp_query
         */
        public function indexAction()
        {
            $output = [];

            $RundizOauth = new \OKVOauth\App\Libraries\RundizOauth();
            $RundizOauth->init();
            if (0 === $RundizOauth->loginMethod) {
                // if login method is using wp only.
                exit;
            }

            if (!$RundizOauth->isRegistrationAllowed()) {
                // if the site does not allow new user registration.
                $output['form_error_msg'] = \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('registrationdisabled');
            } else {
                $OAuthProviders = new \OKVOauth\App\Libraries\OAuthProviders();
                /* @var $OAuthProvider \OKVOauth\App\Libraries\MyOauth\Interfaces\MyOAuthInterface */
                $OAuthProvider = $OAuthProviders->getClass((isset($_REQUEST['rdoauth']) ? sanitize_text_field(wp_unslash($_REQUEST['rdoauth'])) : ''));// phpcs:ignore WordPress.Security.NonceVerification.Recommended
                unset($OAuthProviders);
                if (is_object($OAuthProvider)) {
                    $result = $OAuthProvider->wpRegisterUseOAuth();
                }
                unset($OAuthProvider);
            }// endif;

            if (isset($result) && is_wp_error($result)) {
                $output['form_error_msg'] = $result->get_error_message();
            } elseif (isset($result) && is_array($result) && array_key_exists('email', $result)) {
                $errors = $this->validateRegistration($result['email']);
                if ('' !== $errors->get_error_code()) {
                    // if there is any error from registration validation hooks.
                    $output['form_error_msg'] = $errors->get_error_message();
                } elseif (is_multisite()) {
                    // if multi-site.
                    $random_password = wp_generate_password(20, true, true);
                    $user_id = wpmu_create_user($result['email'], $random_password, $result['email']);// already sent an email to admin in this function.
                    unset($random_password);
                    if (!is_wp_error($user_id)) {
                        wp_safe_redirect(home_url('rd-oauth?rdoauth_subpage=register&rdoauth_result=success'));
                        exit;
                    } else {
                        $output['form_error_msg'] = \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('unableregister');
                    }
                } else {
                    // if NOT multi-site.
                    $random_password = wp_generate_password(20, true, true);
                    $user_id = wp_create_user($result['email'], $random_password, $result['email']);
                    unset($random_password);
                    if (!is_wp_error($user_id)) {
                        // if register success!
                        wp_new_user_notification($user_id, null, 'admin');// notify admin only.
                        wp_safe_redirect(home_url('rd-oauth?rdoauth_subpage=register&rdoauth_result=success'));
                        exit;
                    } else {
                        $output['form_error_msg'] = \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('unableregister');
                    }
                }// endif multisite.
                unset($errors);
            }// endif;

            unset($result, $RundizOauth);

            $this->registerScripts();

            global $wp_query;
            // prevent return 404 status.
            $wp_query->is_404 = false;
            status_header(200);

            // set title of the page.
            // @link https://developer.wordpress.org/reference/hooks/document_title_parts/ Reference.
            add_filter('document_title_parts', function ($title) {
                $title['title'] = __('Rundiz OAuth', 'okv-oauth');
                return $title;
            });

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!isset($output['form_error_msg']) && isset($_REQUEST['rdoauth_result']) && 'success' === $_REQUEST['rdoauth_result']) {
                /* translators: %1$s: Open link, %2$s: Close link */
                $output['form_success_msg'] = sprintf(__('Registration completed. You can now %1$slogin%2$s using selected OAuth provider.', 'okv-oauth'), '<a href="' . wp_login_url() . '">', '</a>');
            }

            $Loader = new \OKVOauth\App\Libraries\Loader();
            $Loader->loadTemplate('okv-oauth/register_v', $output);
            unset($Loader, $output);
            exit;
        }// indexAction


        /**
         * Register styles and scripts.
         */
        public function registerScripts()
        {
            if (!wp_script_is('okv-oauth-login-js', 'registered')) {
                $StylesAndScripts = new \OKVOauth\App\Libraries\StylesAndScripts();
                $StylesAndScripts->registerStylesAndScripts();
                unset($StylesAndScripts);
            }

            wp_enqueue_style('okv-oauth-login-css');
        }// registerScripts


        /**
         * Run WordPress core registration validation hooks to let other plugins restrict the registration.
         * 
         * On single site, this will be call `register_post` action and `registration_errors` filter.  
         * On multisite, this will be call `wpmu_validate_user_signup()` function (that also call `wpmu_validate_user_signup` filter).
         * 
         * @since 1.7.9
         * @param string $email The email that will be use as username and email.
         * @return \WP_Error Return `\WP_Error` object. Use `get_error_code()` to check that it is not empty string for errors.
         */
        protected function validateRegistration($email)
        {
            if (is_multisite()) {
                $result = wpmu_validate_user_signup($email, $email);
                $errors = (isset($result['errors']) && is_wp_error($result['errors']) ? $result['errors'] : new \WP_Error());
                unset($result);
                // this plugin use email as username, ignore username format errors from multisite validation.
                // the email and username duplication were already checked in OAuth provider class.
                $errors->remove('user_name');
                return $errors;
            }

            $sanitized_user_login = sanitize_user($email);
            $errors = new \WP_Error();
            do_action('register_post', $sanitized_user_login, $email, $errors);// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            $errors = apply_filters('registration_errors', $errors, $sanitized_user_login, $email);// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            unset($sanitized_user_login);

            if (!is_wp_error($errors)) {
                $errors = new \WP_Error();
            }
            return $errors;
        }// validateRegistration


    }// Register
}
