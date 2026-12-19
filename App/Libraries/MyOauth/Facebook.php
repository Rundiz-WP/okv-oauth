<?php
/**
 * Facebook login
 * 
 * @package okv-oauth
 * // phpcs:ignoreFile -- no longer supported.
 */


namespace OKVOauth\App\Libraries\MyOauth;

if (!class_exists('\\OKVOauth\\App\\Libraries\\MyOauth\\Facebook')) {
    /**
     * Facebook OAuth class.
     * 
     * @link https://developers.facebook.com/docs/facebook-login/manually-build-a-login-flow Manual build reference.
     * @link https://developers.facebook.com/docs/graph-api/securing-requests Reference.
     * @link https://developers.facebook.com/docs/facebook-login/security Security guide.
     * @link https://developers.facebook.com/docs/facebook-login/web Reference.
     * @link https://developers.facebook.com/docs/facebook-login/handling-declined-permissions Handling declined reference.
     * @link https://developers.facebook.com/docs/facebook-login/reauthentication Re-authentication reference.
     * @link https://developers.facebook.com/tools/explorer/145634995501895/ Tools.
     */
    class Facebook implements Interfaces\MyOAuthInterface
    {


        use \OKVOauth\App\AppTrait;


        /**
         * @var resource The cUrl resource.
         */
        protected $ch;


        /**
         * @link https://developers.facebook.com/docs/facebook-login/permissions/ Reference for scopes.
         * @var array The required scopes.
         */
        protected $requiredScopes = ['public_profile', 'email'];


        /**
         * Initialize cURL and set common option.
         */
        protected function curlInit()
        {
            $this->ch = curl_init();

            curl_setopt($this->ch, CURLOPT_RETURNTRANSFER, true);
        }// curlInit


        /**
         * Verify code and get access token.
         * 
         * @since 1.7.9 Added argument `$code_verifier`.
         * @link https://developers.facebook.com/docs/facebook-login/manually-build-a-login-flow#exchangecode Reference.
         * @global array $okv_oauth_options
         * @param string $code The code got from Facebook.
         * @param string $redirect_uri Redirect URI.
         * @param string $code_verifier Optional PKCE code verifier.
         * @return mixed Return false on failure, return object on success.
         */
        protected function getAccessToken($code, $redirect_uri, $code_verifier = '')
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            if (is_array($okv_oauth_options)) {
                if (
                    array_key_exists('facebook_login_enable', $okv_oauth_options) &&
                    array_key_exists('facebook_app_id', $okv_oauth_options) &&
                    array_key_exists('facebook_app_secret', $okv_oauth_options)
                ) {
                    $this->curlInit();
                    $oauth_url = 'https://graph.facebook.com/v6.0/oauth/access_token' .
                        '?client_id=' . rawurlencode($okv_oauth_options['facebook_app_id']) .
                        '&redirect_uri=' . rawurlencode($redirect_uri) .
                        '&client_secret=' . rawurlencode($okv_oauth_options['facebook_app_secret']) .
                        '&code=' . rawurlencode($code);
                    if (is_string($code_verifier) && '' !== $code_verifier) {
                        $oauth_url .= '&code_verifier=' . rawurlencode($code_verifier);
                    }
                    curl_setopt($this->ch, CURLOPT_URL, $oauth_url);
                    unset($oauth_url);

                    $result = curl_exec($this->ch);
                    \OKVOauth\App\Libraries\Logger::writeLog('Facebook OAuth access token result:' . PHP_EOL . $result);
                    $result = json_decode($result);

                    curl_close($this->ch);

                    if (is_object($result) && isset($result->access_token)) {
                        $result->permissions = $this->getPermissions($result->access_token, $okv_oauth_options['facebook_app_secret']);
                        if (isset($result->permissions->data) && is_array($result->permissions->data)) {
                            $verifyScopes = false;
                            foreach ($result->permissions->data as $key => $item) {
                                if (
                                    isset($item->permission) && 
                                    isset($item->status) && 
                                    is_scalar($item->permission) &&
                                    in_array($item->permission, $this->requiredScopes) &&
                                    strtolower($item->status) === 'granted'
                                ) {
                                    $verifyScopes = true;
                                } else {
                                    $verifyScopes = false;
                                    break;
                                }
                            }// endforeach;
                            unset($item, $key);

                            if (true !== $verifyScopes) {
                                $result->access_token = null;
                                $result->rdoauth_error = 'missingrequiredscope';
                            }
                        }
                    } else {
                        if (isset($result->error)) {
                            $result->rdoauth_error = 'invalidoauthsettings';
                        }
                    }

                    return $result;
                }
            }

            return false;
        }// getAccessToken


        /**
         * {@inheritDoc}
         * 
         * @link https://developers.facebook.com/docs/facebook-login/manually-build-a-login-flow#logindialog Reference
         */
        public function getAuthUrl($redirect_uri)
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            if (is_array($okv_oauth_options)) {
                if (
                    array_key_exists('facebook_login_enable', $okv_oauth_options) &&
                    array_key_exists('facebook_app_id', $okv_oauth_options) &&
                    array_key_exists('facebook_app_secret', $okv_oauth_options)
                ) {
                    $stateParams = \OKVOauth\App\Libraries\OAuthState::create('facebook', $redirect_uri);
                    $oauth_url = 'https://www.facebook.com/v6.0/dialog/oauth' .
                        '?client_id=' . rawurlencode($okv_oauth_options['facebook_app_id']) .
                        '&auth_type=rerequest' .
                        '&response_type=code' .
                        '&scope=email' .
                        '&redirect_uri=' . rawurlencode($redirect_uri) .
                        '&state=' . rawurlencode($stateParams['state']) .
                        '&code_challenge=' . rawurlencode($stateParams['code_challenge']) .
                        '&code_challenge_method=' . rawurlencode($stateParams['code_challenge_method']);
                    unset($stateParams);
                    return $oauth_url;
                }
            }

            return '';
        }// getAuthUrl


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7
         */
        public function getIconClasses()
        {
            return 'fa-brands fa-facebook-f fa-fw';
        }// getIconClasses


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7
         */
        public function getProviderName()
        {
            return __('Facebook', 'okv-oauth');
        }// getProviderName


        /**
         * Get permissions
         * 
         * This method was called from `getAccessToken()`.
         * 
         * @link https://developers.facebook.com/docs/facebook-login/permissions Permissions reference.
         * @param string $access_token
         * @param string $app_secret
         * @return object
         */
        private function getPermissions($access_token, $app_secret)
        {
            $this->curlInit();

            $oauth_url = 'https://graph.facebook.com/me/permissions' .
                '?access_token=' . rawurlencode($access_token) .
                '&appsecret_proof=' . rawurlencode(hash_hmac('sha256', $access_token, $app_secret));
            curl_setopt($this->ch, CURLOPT_URL, $oauth_url);
            unset($oauth_url);

            $result = curl_exec($this->ch);
            \OKVOauth\App\Libraries\Logger::writeLog('Facebook get permissions:' . PHP_EOL . $result);
            $result = json_decode($result);

            curl_close($this->ch);

            return $result;
        }// getPermissions


        /**
         * Get user profile info.
         * 
         * @link https://developers.facebook.com/docs/graph-api/using-graph-api/ Using Graph reference.
         * @link https://developers.facebook.com/docs/graph-api/advanced Graph advanced use reference.
         * @global array $okv_oauth_options
         * @param string $access_token The access token got from Facebook.
         * @return object Return Facebook object result.
         */
        protected function getUserProfileInfo($access_token)
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            $this->curlInit();

            $oauth_url = 'https://graph.facebook.com/me' .
                '?fields=id,name,email,picture.width(2000).height(2000)' .
                '&access_token=' . rawurlencode($access_token) .
                '&appsecret_proof=' . rawurlencode(hash_hmac('sha256', $access_token, (isset($okv_oauth_options['facebook_app_secret']) ? $okv_oauth_options['facebook_app_secret'] : '')));
            // fields that were removed due to deprecated: verified.
            curl_setopt($this->ch, CURLOPT_URL, $oauth_url);
            unset($oauth_url);

            $result = curl_exec($this->ch);
            \OKVOauth\App\Libraries\Logger::writeLog('Facebook get user profile info:' . PHP_EOL . $result);
            $result = json_decode($result);

            curl_close($this->ch);

            return $result;
        }// getUserProfileInfo


        /**
         * {@inheritDoc}
         */
        public function wpCheckEmailNotExists()
        {
            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from facebook, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = get_edit_user_link() . '?rdoauth=facebook';
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'facebook', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token)) {
                    $access_token = $result->access_token;
                } elseif (isset($result->error) && is_scalar($result->error)) {
                    // there is errors from Facebook.
                    unset($access_token);
                    return new \WP_Error('okv_oauth_invalid_oauth_settings', sprintf(\OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidoauthsettings'), $result->error));
                } else {
                    // invalid token.
                    unset($access_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                if (isset($access_token)) {
                    $result = $this->getUserProfileInfo($access_token);
                    if (isset($result->id) && isset($result->email)) {
                        // got user profile and verified.
                        // verified property (field) were removed in v3.1
                        $user = get_user_by('email', $result->email);
                        if (false === $user && !is_wp_error($user)) {
                            // not found user by this email.
                            // success
                            return $result->email;
                        } else {
                            // email is already exists.
                            unset($access_token, $result, $user);
                            return new \WP_Error('okv_oauth_email_exists', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailalreadyinuse_tryanother'));
                        }
                    } else {
                        unset($access_token, $result);
                        return new \WP_Error('okv_oauth_user_notverified', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('usernotverified'));
                    }
                    unset($result);
                }
            }// endif; there is no code from service provider.

            return;
        }// wpCheckEmailNotExists


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpLoginWithFacebook()`
         */
        public function wpLoginUseOAuth()
        {
            if (isset($_REQUEST['error'])) {
                return new \WP_Error('okv_oauth_tryagain', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('tryagain'));
            }

            $user = null;

            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from fb, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = home_url('rd-oauth?rdoauth=facebook');
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'facebook', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token)) {
                    $access_token = $result->access_token;
                } elseif (isset($result->rdoauth_error)) {
                    return new \WP_Error('okv_oauth_autherror', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage($result->rdoauth_error));
                } else {
                    unset($access_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }
                unset($result);

                if (isset($access_token)) {
                    $result = $this->getUserProfileInfo($access_token);
                    if (isset($result->id) && isset($result->email)) {
                        // got user profile and verified.
                        // verified property (field) were removed in v3.1
                        $user = get_user_by('email', $result->email);
                        if (false !== $user && !is_wp_error($user)) {
                            // found user by this email.
                            // keep $user because we will use it as return value.
                            // set token cookie.
                            setcookie('okv_oauth_facebook_tokens', $access_token, time()+(2 * DAY_IN_SECONDS), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '');
                            // complete.
                        } else {
                            // user was not found.
                            // in case that to create user instead, add the code here.
                            unset($access_token, $result, $user);
                            return new \WP_Error('okv_oauth_user_notfound', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailnotfoundinwordpress'));
                        }
                    } else {
                        unset($access_token, $result);
                        return new \WP_Error('okv_oauth_user_notverified', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('usernotverified'));
                    }
                    unset($result);
                }
                unset($access_token);
            }// endif; there is no code from service provider.

            return $user;
        }// wpLoginUseOAuth


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpLogoutWithFacebook()`
         */
        public function wpLogoutUseOAuth()
        {
            setcookie('okv_oauth_facebook_tokens', '', (time()-(365 * DAY_IN_SECONDS)), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '' );
        }// wpLogoutUseOAuth


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpRegisterWithFacebook()`.
         */
        public function wpRegisterUseOAuth()
        {
            if (isset($_REQUEST['error'])) {
                return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('tryagain'));
            }

            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from fb, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = home_url('rd-oauth?rdoauth_subpage=register&rdoauth=facebook');
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'facebook', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token)) {
                    $access_token = $result->access_token;
                } elseif (isset($result->rdoauth_error)) {
                    unset($access_token);
                    return new \WP_Error('okv_oauth_err', $result->rdoauth_error);
                } else {
                    unset($access_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }
                unset($result);

                if (isset($access_token)) {
                    $result = $this->getUserProfileInfo($access_token);
                    if (isset($result->id) && isset($result->email)) {
                        // got user profile and verified.
                        // verified property (field) were removed in v3.1
                        if (email_exists($result->email) === false && username_exists($result->email) === false) {
                            // if user that is using this email is NOT already exists (yay).
                            setcookie('okv_oauth_facebook_tokens', $access_token, time()+(2 * DAY_IN_SECONDS), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '');
                            $output['access_token'] = $access_token;
                            $output['email'] = $result->email;
                            return $output;
                        } else {
                            unset($access_token, $result);
                            return new \WP_Error('okv_oauth_email_already_inuse', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailalreadyinuse'));
                        }
                    } else {
                        unset($access_token, $result);
                        return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('usernotverified'));
                    }
                    unset($result);
                }
                unset($access_token);
            }// endif; there is no code from service provider.

            return null;
        }// wpRegisterUseOAuth


    }
}