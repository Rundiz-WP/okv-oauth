<?php
/**
 * Hooks into login page.
 * 
 * @package okv-oauth
 */


namespace OKVOauth\App\Controllers\Front;


if (!class_exists('\\OKVOauth\\App\\Controllers\\Front\\HookLoginPage')) {
    /**
     * Hook login page class.
     */
    class HookLoginPage extends \OKVOauth\App\Libraries\RundizOauth implements \OKVOauth\App\Controllers\ControllerInterface
    {


        /**
         * Enqueue styles and scripts for edit profile page.
         * 
         * @link https://developer.wordpress.org/reference/hooks/admin_enqueue_scripts/ Reference.
         * @param string $hook The current admin page.
         */
        public function adminEnqueueScripts($hook)
        {
            if (is_admin() && 'profile.php' === $hook) {
                wp_enqueue_style('okv-oauth-login-css');
                wp_enqueue_style('okv-oauth-font-awesome6');
            }
        }// adminEnqueueScripts


        /**
         * Disallow password reset if setting is using OAuth only.
         * 
         * @link https://developer.wordpress.org/reference/hooks/allow_password_reset/ Reference.
         * @param bool $allow Whether to allow the password to be reset. Default `true`.
         * @param int $user_id The ID of the user attempting to reset a password.
         * @return bool
         */
        public function allowPasswordReset($allow, $user_id)
        {
            $this->init();

            if (2 === $this->loginMethod) {
                $allow = false;
            }

            return $allow;
        }// allowPasswordReset


        /**
         * Add notice, error (if available).
         * 
         * This is useful in edit profile page.
         * 
         * @link https://stackoverflow.com/questions/1242328/wordpress-displaying-an-error-message-hook-admin-notices-fails-on-wp-insert-p Reference.
         */
        public function adminNotice()
        {
            $output = get_transient('okv_oauth_error');
            if ($output) {
                delete_transient('okv_oauth_error');
                $output = maybe_unserialize(stripslashes_deep($output));

                if (is_array($output) && array_key_exists('class', $output) && array_key_exists('message', $output)) {
                    $Loader = new \OKVOauth\App\Libraries\Loader();
                    $Loader->loadView('Admin/adminNotice_v', $output);
                    unset($Loader);
                }
            }
            unset($output);
        }// adminNotice


        /**
         * Set cookie expiration.
         * 
         * @link https://developer.wordpress.org/reference/hooks/auth_cookie_expiration/ Reference.
         * @global array $okv_oauth_options
         * @param int $length Duration of the expiration period in seconds.
         * @param int $user_id User ID.
         * @param bool $remember Whether to remember the user login. Default false.
         */
        public function authCookieExpiration($length, $user_id, $remember = false)
        {
            if (!is_numeric($user_id)) {
                $user_id = 0;
            }

            if (!is_bool($remember)) {
                $remember = false;
            }

            $this->init();

            global $okv_oauth_options;

            if (is_array($okv_oauth_options)) {
                if (array_key_exists('login_expiration', $okv_oauth_options) &&
                    !empty($okv_oauth_options['login_expiration']) &&
                    intval($okv_oauth_options['login_expiration']) > 0
                ) {
                    // if login expiration was set, get its length as new length for next checking.
                    $newLength = intval($okv_oauth_options['login_expiration']);
                }

                if (isset($newLength) && (2 === $this->loginMethod || true === $remember)) {
                    // if rundiz oauth settings is using oauth only OR normal login form and user tick on remember me.
                    // remove filter hook to prevent call hook loop into itself (here, again).
                    remove_filter('auth_cookie_expiration', [$this, 'authCookieExpiration']);
                    // call to the same filter hook to allow other plugins to override login expiration.
                    $length = apply_filters('auth_cookie_expiration', $newLength * DAY_IN_SECONDS, $user_id, $remember);// phpcs:ignore
                }

                unset($newLength);
            }// endif;

            return $length;
        }// authCookieExpiration


        /**
         * Check that plugin setting is using OAuth only and if there is form submitted then show the error message.
         * 
         * This hook was called every time you visit /wp-login.php page.
         * 
         * @link https://developer.wordpress.org/reference/hooks/authenticate/ Reference.
         * @link https://ben.lobaugh.net/blog/7175/wordpress-replace-built-in-user-authentication Reference.
         * @param null|\WP_User|\WP_Error $user `WP_User` if the user is authenticated. `WP_Error` or `null` otherwise.
         * @param string $username Username or email address.
         * @param string $password User password.
         * @return null|\WP_User|\WP_Error
         */
        public function authenticate($user, $username, $password)
        {
            $this->init();

            if (2 === $this->loginMethod && (!empty($username) || !empty($password))) {
                // if using oauth only but there is form data submitted.
                // show the error message.
                return new \WP_Error('okv_oauth_login_error', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('originallogindisabled'));
            }

            return $user;
        }// authenticate


        /**
         * Add buttons into edit account page.
         * 
         * Useful for WooCommerce.
         */
        public function editAccountChangeEmailButton()
        {
            $this->init();

            if (true === $this->useOauth) {
                global $okv_oauth_options;

                $Loader = new \OKVOauth\App\Libraries\Loader();
                $Loader->loadTemplate('okv-oauth/partials/editAccountChangeEmailButton_v', ['okv_oauth_options' => $okv_oauth_options]);
                unset($Loader);
            }
        }// editAccountChangeEmailButton


        /**
         * Add buttons into edit own profile before name section.
         * 
         * @link https://developer.wordpress.org/reference/hooks/profile_personal_options/
         * @param \WP_User $user The current `WP_User` object.
         */
        public function editOwnProfilePersonalOptions($user)
        {
            $this->init();

            if (true === $this->useOauth) {
                global $okv_oauth_options;

                $Loader = new \OKVOauth\App\Libraries\Loader();
                $Loader->loadView('Admin/editOwnProfilePersonalOptions_v', ['okv_oauth_options' => $okv_oauth_options]);
                unset($Loader);
            } else {
                return false;
            }
        }// editOwnProfilePersonalOptions


        /**
         * Perform change an email with OAuth.
         * 
         * @link https://developer.wordpress.org/reference/hooks/load-page_hook/ Reference.
         */
        public function loadProfile()
        {
            $this->init();

            if (1 === $this->loginMethod || 2 === $this->loginMethod) {
                // if rundiz oauth settings is using wp+oauth (1) or oauth only (2).
                global $okv_oauth_options;

                // The nonce verification will be called by WP core. It is no need here.
                // phpcs:disable WordPress.Security.NonceVerification.Recommended 
                $providerKey = (isset($_REQUEST['rdoauth']) && is_string($_REQUEST['rdoauth']) ? sanitize_text_field(wp_unslash($_REQUEST['rdoauth'])) : '');
                $action = (isset($_GET['rdoauth_action']) && is_string($_GET['rdoauth_action']) ? sanitize_text_field(wp_unslash($_GET['rdoauth_action'])) : '');
                // phpcs:enable WordPress.Security.NonceVerification.Recommended 

                if ('start' === $action && '' !== $providerKey && is_array($okv_oauth_options)) {
                    $OAuthProviders = new \OKVOauth\App\Libraries\OAuthProviders();
                    $enabledClasses = $OAuthProviders->getClasses($okv_oauth_options);
                    unset($OAuthProviders);
                    if (is_array($enabledClasses) && isset($enabledClasses[$providerKey]) && is_object($enabledClasses[$providerKey])) {
                        $authUrl = $enabledClasses[$providerKey]->getAuthUrl(get_edit_user_link() . '?rdoauth=' . $providerKey);
                        unset($enabledClasses);
                        if ('' !== $authUrl) {
                            \OKVOauth\App\Libraries\OAuthState::redirectToProvider($authUrl);
                        }
                    }
                    unset($enabledClasses);
                    wp_safe_redirect(get_edit_user_link());
                    exit;
                }

                $OAuthProviders = new \OKVOauth\App\Libraries\OAuthProviders();
                $OAuthClass = $OAuthProviders->getClass($providerKey);
                if (is_object($OAuthClass)) {
                    $email = $OAuthClass->wpCheckEmailNotExists();
                }
                unset($OAuthClass, $OAuthProviders, $providerKey, $action);

                if (isset($email)) {
                    if (!is_wp_error($email) && is_scalar($email)) {
                        $user_id = get_current_user_id();
                        $user = get_user_by('ID', $user_id);
                        wp_update_user([
                            'ID' => $user->ID, 
                            'user_email' => $email,
                        ]);
                        do_action('okv_oauth_changeemail_success', $user->ID, $email);
                        unset($email, $user, $user_id);

                        set_transient(
                            'okv_oauth_error', 
                            maybe_serialize([
                                'class' => 'notice-success', 
                                'message' => __('Your email has been changed.', 'okv-oauth'),
                            ])
                        );
                    } elseif (is_wp_error($email)) {
                        set_transient(
                            'okv_oauth_error', 
                            maybe_serialize([
                                'class' => 'notice-error', 
                                'message' => $email->get_error_message(),
                            ])
                        );
                    }

                    wp_safe_redirect(get_edit_user_link());
                    exit;
                }

                \OKVOauth\App\Libraries\OAuthState::ensureBrowserTokenCookie();
            }
        }// loadProfile


        /**
         * Add CSS to login/register page.
         * 
         * @link https://developer.wordpress.org/reference/hooks/login_enqueue_scripts/ Reference.
         */
        public function loginEnqueueScripts()
        {
            $this->init();

            if (!wp_script_is('okv-oauth-font-awesome6', 'registered')) {
                $StylesAndScripts = new \OKVOauth\App\Libraries\StylesAndScripts();
                $StylesAndScripts->registerStylesAndScripts();
                unset($StylesAndScripts);
            }

            if (true === $this->useOauth) {
                // if choose login method as wp login with oauth or oauth only.
                // This hook is for enqueue styles/scripts only. There is no form processing here. So, nonce is no need.
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
                $action = (isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '');
                if (!in_array($action, ['postpass', 'logout', 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'register', 'login'], true) && false === has_filter('login_form_' . $action )) {
                    $action = 'login';
                }

                switch ($action) {
                    case 'postpass':
                    case 'logout':
                    case 'lostpassword':
                        if (2 === $this->loginMethod) {
                            $lost_password_handle = 'okv-oauth-lostpassword';
                            wp_enqueue_script(
                                $lost_password_handle, 
                                plugin_dir_url(OKVOAUTH_FILE) . 'assets/js/rd-oauth-lostpassword.js', 
                                [], 
                                OKVOAUTH_VERSION, 
                                true
                            );
                            wp_localize_script(
                                $lost_password_handle, 
                                'RdOauthLostPassword', 
                                [
                                    'loginMethod' => $this->loginMethod,
                                ]
                            );
                            unset($lost_password_handle);
                        }
                        break;
                    case 'retrievepassword':
                    case 'resetpass':
                    case 'rp':
                        break;
                    case 'register':
                    case 'login':
                    default:
                        wp_enqueue_style('okv-oauth-login-css');
                        wp_enqueue_style('okv-oauth-font-awesome6');
                }

                if (isset($action) && 'register' === $action) {
                    // if in register page.
                    $register_handle = 'okv-oauth-register';
                    wp_enqueue_script(
                        $register_handle, 
                        plugin_dir_url(OKVOAUTH_FILE) . 'assets/js/rd-oauth-register.js', 
                        [], 
                        OKVOAUTH_VERSION, 
                        true
                    );
                    wp_localize_script(
                        $register_handle, 
                        'RdOauthRegister', 
                        [
                            'loginMethod' => $this->loginMethod,
                        ]
                    );
                    unset($register_handle);
                } elseif (isset($action) && 'login' === $action) {
                    // if in login page.
                    $login_handle = 'okv-oauth-login-js';
                    wp_enqueue_script(
                        $login_handle, 
                        plugin_dir_url(OKVOAUTH_FILE) . 'assets/js/rd-oauth-login.js', 
                        [], 
                        OKVOAUTH_VERSION, 
                        true
                    );
                    wp_localize_script(
                        $login_handle, 
                        'RdOauthLogin', 
                        [
                            'loginMethod' => $this->loginMethod,
                        ]
                    );
                    unset($login_handle);
                }
            }
        }// loginEnqueueScripts


        /**
         * Add buttons into login form.
         * 
         * @link https://developer.wordpress.org/reference/hooks/login_form/ Reference.
         * @global array $okv_oauth_options
         */
        public function loginForm()
        {
            $this->init();

            if (true === $this->useOauth) {
                global $okv_oauth_options;

                $Loader = new \OKVOauth\App\Libraries\Loader();
                $Loader->loadTemplate('okv-oauth/partials/loginForm_v', ['okv_oauth_options' => $okv_oauth_options]);
                unset($Loader);
            } else {
                return false;
            }
        }// loginForm


        /**
         * Display lost password form disabled if settings is using OAuth only.
         * 
         * @link https://developer.wordpress.org/reference/hooks/lostpassword_form/ Reference.
         */
        public function lostPasswordForm()
        {
            $this->init();

            if (2 === $this->loginMethod) {
                // if using oauth only.
                // not allow to lost password because user have to login using OAuth service provider.
                $Loader = new \OKVOauth\App\Libraries\Loader();
                $Loader->loadTemplate('okv-oauth/partials/lostPasswordForm_v');
                unset($Loader);
            }
        }// lostPasswordForm


        /**
         * Disable lost password function if settings is using OAuth only.
         * 
         * @link https://developer.wordpress.org/reference/hooks/lostpassword_post/ Reference.
         * @link https://developer.wordpress.org/reference/hooks/retrieve_password/ Reference.
         */
        public function lostPasswordPost()
        {
            $this->init();

            if (2 === $this->loginMethod) {
                exit;
            }
        }// lostPasswordPost


        /**
         * Add buttons to register page.
         * 
         * @link https://developer.wordpress.org/reference/hooks/register_form/ Reference.
         * @global array $okv_oauth_options
         */
        public function registerForm()
        {
            $this->init();

            if (true === $this->useOauth && $this->isRegistrationAllowed()) {
                global $okv_oauth_options;
                $active_signup = get_site_option('registration', 'none');// 'all', 'none', 'blog', or 'user'

                $Loader = new \OKVOauth\App\Libraries\Loader();
                $Loader->loadTemplate(
                    'okv-oauth/partials/registerForm_v', 
                    [
                        'okv_oauth_options' => $okv_oauth_options, 
                    ]
                );
                unset($Loader);
            } else {
                return false;
            }
        }// registerForm


        /**
         * {@inheritDoc}
         */
        public function registerHooks()
        {
            // remember redirect_to querystring and set to session for use in this plugin page.
            add_action('login_init', [$this, 'rememberRedirectTo']);

            // add css to login page.
            add_action('login_enqueue_scripts', [$this, 'loginEnqueueScripts']);

            // register page. -------------------------------------------------------------------
            // add buttons to register page.
            add_action('register_form', [$this, 'registerForm']);
            // add buttons to wp-signup.php page.
            add_action('signup_extra_fields', [$this, 'registerForm']);
            add_action('before_signup_header', [$this, 'wpSignupEnqueueScripts']);
                // the same as above but only for woocommerce. (needs style and script manually).
                add_action('woocommerce_register_form_start', [$this, 'registerForm']);
                // the same as above but only for woocommerce. (needs style and script manually).
                add_action('woocommerce_after_checkout_registration_form', [$this, 'registerForm']);
            // perform register action with OAuth. using /rd-oauth?rdoauth_subpage=register custom front-end page instead.
            // after register form submitted but before add. for create validation.
            add_filter('registration_errors', [$this, 'registrationErrors'], 10, 3);
                // the same as above but only for woocommerce. (needs style and script manually).
                add_filter('woocommerce_registration_errors', [$this, 'registrationErrors'], 10, 3);
            // check that if plugin setting using OAuth only and registration option is 'user' then set this value to none.
            add_filter('wpmu_active_signup', [$this, 'wpSignupActiveValue']);

            // login page. ----------------------------------------------------------------------
            // add buttons into login page.
            add_action('login_form', [$this, 'loginForm']);
                // the same as above but only for woocommerce. (needs style and script manually).
                add_action('woocommerce_login_form_start', [$this, 'loginForm']);
            // set authenticate cookie expiration.
            add_filter('auth_cookie_expiration', [$this, 'authCookieExpiration'], 10, 3);
            // check that settings is using OAuth only and if there is form submitted then show the error.
            add_filter('authenticate', [$this, 'authenticate'], 30, 3);

            // lost password page. ------------------------------------------------------------
            // display error at lost password form if using OAuth only.
            add_action('lostpassword_form', [$this, 'lostPasswordForm']);
            // hooks into lost password after form submitted but before process.
            add_action('lostpassword_post', [$this, 'lostPasswordPost']);
            add_action('retreive_password', [$this, 'lostPasswordPost']);
            add_action('retrieve_password', [$this, 'lostPasswordPost']);
            add_filter('send_retrieve_password_email', [$this, 'retrievePassword'], 10, 3);
            // disallow password to be reset if using OAuth only.
            add_filter('allow_password_reset', [$this, 'allowPasswordReset'], 10, 2);

            // edit profile page. (admin section) ---------------------------------------------
            // display error message (if available).
            add_action('admin_notices', [$this, 'adminNotice']);
                // same as above but for user only.
                add_action('user_admin_notices', [$this, 'adminNotice']);
            // prevent user manually change their email if settings is using OAuth only.
            add_action('personal_options_update', [$this, 'updateOwnProfile'], 10, 1);
                // same as above but for woocommerce edit account.
                add_filter('woocommerce_save_account_details_errors', [$this, 'wcPreventEmailChange'], 10, 2);
            // add css to admin edit profile page.
            add_action('admin_enqueue_scripts', [$this, 'adminEnqueueScripts']);
            // add buttons into edit own profile page.
            add_action('profile_personal_options', [$this, 'editOwnProfilePersonalOptions']);
            // add change email buttons for woocommerce edit profile page.
            add_action('woocommerce_edit_account_form_start', [$this, 'editAccountChangeEmailButton']);
            // perform change email with OAuth.
            add_action('load-profile.php', [$this, 'loadProfile']);
                // same as above but for woocommerce only by change the billing email.
                add_action('okv_oauth_changeemail_success', [$this, 'wcChangeBillingEmailUsingOAuth'], 10, 2);

            // on logout, remove any cookies that used while register/login
            add_action('wp_logout', [$this, 'wpLogout']);
        }// registerHooks


        /**
         * Add validations
         * 
         * @link https://developer.wordpress.org/reference/hooks/registration_errors/ Reference.
         * @param \WP_Error $errors A `WP_Error` object containing any errors encountered during registration.
         * @param string $sanitized_user_login User’s username after it has been sanitized.
         * @param string $user_email User’s email.
         * @return object
         */
        public function registrationErrors(\WP_Error $errors, $sanitized_user_login, $user_email)
        {
            $this->init();

            if (
                2 === $this->loginMethod &&
                (
                    (
                        // The nonce verification will be called by WP core. It is no need here.
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
                        isset($_SERVER['REQUEST_METHOD']) &&
                        'POST' === strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])))
                    ) ||
                    // The nonce verification will be called by WP core. It is no need here.
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    isset($_REQUEST['user_email'])
                )
            ) {
                // if use oauth only but have form submitted.
                $errors->add('register-form-disabled', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('originalregisterdisabled'));
            }

            return $errors;
        }// registrationErrors


        /**
         * Remember redirect to querystring and set to session for use later.
         * 
         * @link https://developer.wordpress.org/reference/hooks/login_init/ Reference.
         */
        public function rememberRedirectTo()
        {
            $this->init();

            if ($this->useOauth) {
                \OKVOauth\App\Libraries\OAuthState::ensureBrowserTokenCookie();

                // The nonce verification will be called by WP core. It is no need here.
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
                if (isset($_REQUEST['redirect_to'])) {
                    if (session_status() === PHP_SESSION_NONE) {
                        session_start();
                    }

                    // The nonce verification will be called by WP core. It is no need here.
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    $_SESSION['okv-oauth_redirect_to'] = sanitize_text_field(wp_unslash($_REQUEST['redirect_to']));

                    session_write_close();
                }
            }
        }// rememberRedirectTo


        /**
         * Check that to send the retrieve password email or not.
         * 
         * @link https://developer.wordpress.org/reference/hooks/send_retrieve_password_email/ Reference.
         * @since 1.5.6
         * @param bool $send Send indicate. Default is `true`.
         * @param string $user_login The username for the user.
         * @param \WP_User $user_data WP_User object.
         * @return bool
         */
        public function retrievePassword($send, $user_login, \WP_User $user_data)
        {
            $this->init();

            if (2 === $this->loginMethod) {
                $send = false;
            }

            return $send;
        }// retrievePassword


        /**
         * Validate and detect email changes while using OAuth only is not allowed.
         * 
         * @link https://developer.wordpress.org/reference/hooks/personal_options_update/ Reference.
         * @global array $okv_oauth_options
         * @param int $user_id The user ID.
         */
        public function updateOwnProfile($user_id)
        {
            $this->init();

            global $okv_oauth_options;

            if (true === $this->useOauth && 2 === $this->loginMethod && is_numeric($user_id)) {
                // if using OAuth only.
                $current_user = get_user_by('id', $user_id);

                // phpcs:ignore WordPress.Security.NonceVerification.Missing
                if (isset($_POST['email']) && isset($current_user->user_email) && $_POST['email'] !== $current_user->user_email) {
                    // if detecting email changes while it is using OAuth only. No, do not allow. restore the post email value.
                    $_POST['email'] = $current_user->user_email;
                    // trigger no change email error.
                    // @link https://developer.wordpress.org/reference/hooks/user_profile_update_errors/ Reference.
                    // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                    add_action('user_profile_update_errors', function ($errors, $update, $user) {
                        $errors->add('donot-manually-change-email', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('donotmanuallychangeemail'));
                    }, 10, 3);
                }

                unset($current_user);
            }
        }// updateOwnProfile


        /**
         * WooCommerce change billing email using OAuth.
         * 
         * @param int $user_id The user ID.
         * @param string $new_email New email address.
         */
        public function wcChangeBillingEmailUsingOAuth($user_id, $new_email = null)
        {
            if (is_numeric($user_id) && !empty($new_email) && is_email($new_email) && class_exists('\\WooCommerce')) {
                // the code below this line copy from class-wc-from-handler.php in WooCommerce.
                // it is in WC_Form_Handler class save_account_details() method.
                $customer = new \WC_Customer($user_id);
                $customer->set_billing_email($new_email);
                $customer->save();
            }
        }// wcChangeBillingEmailUsingOAuth


        /**
         * Prevent user manually change email in WooCommerce.
         * 
         * @global array $okv_oauth_options
         * @param \WP_Error $errors The `WP_Error` object.
         * @param object $user The user object.
         */
        public function wcPreventEmailChange(&$errors = null, &$user = null)
        {
            if (!class_exists('\\WooCommerce')) {
                return;
            }

            $this->init();

            global $okv_oauth_options;

            if (true === $this->useOauth && 2 === $this->loginMethod) {
                if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])))) {
                    $current_user = get_user_by('id', get_current_user_id());
                    $current_email = $current_user->user_email;
                    $account_email = !empty($_POST['account_email']) ? wc_clean($_POST['account_email']) : '';// phpcs:ignore
                    unset($current_user);

                    if (strtolower($account_email) !== strtolower($current_email) && is_object($errors)) {
                        $errors->add('okv_oauth_dontchange_email', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('donotmanuallychangeemail'));
                    }
                }
            }
        }// wcPreventEmailChange


        /**
         * Logout and remove any cookies that use while register or login.
         * 
         * @link https://codex.wordpress.org/Plugin_API/Action_Reference/wp_logout Reference.
         */
        public function wpLogout()
        {
            $OAuthProviders = new \OKVOauth\App\Libraries\OAuthProviders();
            $providers = $OAuthProviders->getAllClasses();
            unset($OAuthProviders);
            if (is_array($providers)) {
                foreach ($providers as $providerKey => $OAuthClass) {
                    /* @var $OAuthClass \OKVOauth\App\Libraries\MyOauth\Interfaces\MyOAuthInterface */
                    $OAuthClass->wpLogoutUseOAuth();
                }// endforeach;
                unset($OAuthClass, $providerKey);
            }// endif;
            unset($providers);
        }// wpLogout


        /**
         * Check that plugin setting is using OAuth only and registration option is 'user' then set this value to none.
         * 
         * @param string $active_signup String that returns registration type. 
         *                                              The value can be 'all', 'none', 'blog', or 'user'.
         * @return string
         */
        public function wpSignupActiveValue($active_signup)
        {
            $this->init();

            $active_signup_option = get_site_option('registration', 'none');// 'all', 'none', 'blog', or 'user'

            if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])))) {
                if ('user' === $active_signup_option && true === $this->useOauth && 2 === $this->loginMethod) {
                    $active_signup = 'none';
                }
            }

            return $active_signup;
        }// wpSignupActiveValue


        /**
         * Enqueue scripts and styles for wp-signup.php page.
         */
        public function wpSignupEnqueueScripts()
        {
            $this->init();

            if ($this->useOauth) {
                \OKVOauth\App\Libraries\OAuthState::ensureBrowserTokenCookie();
            }

            if (!wp_script_is('okv-oauth-font-awesome6', 'registered')) {
                $StylesAndScripts = new \OKVOauth\App\Libraries\StylesAndScripts();
                $StylesAndScripts->registerStylesAndScripts();
                unset($StylesAndScripts);
            }

            wp_enqueue_style('okv-oauth-login-css');
            wp_enqueue_style('okv-oauth-font-awesome6');
            $handle_signup = 'okv-oauth-wpsignup';
            wp_enqueue_script(
                $handle_signup, 
                plugin_dir_url(OKVOAUTH_FILE) . 'assets/js/rd-oauth-wpsignup.js', 
                [], 
                OKVOAUTH_VERSION, 
                true
            );
            wp_localize_script(
                $handle_signup, 
                'RdOauthRegister', 
                [
                    'active_signup' => get_site_option('registration', 'none'),// 'all', 'none', 'blog', or 'user'
                    'loginMethod' => $this->loginMethod,
                ]
            );
            unset($handle_signup);
        }// wpSignupEnqueueScripts


    }// HookLoginPage
}
