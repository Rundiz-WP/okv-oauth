<?php
/**
 * Google login
 * 
 * @package okv-oauth
 */


namespace OKVOauth\App\Libraries\MyOauth;


if (!class_exists('\\OKVOauth\\App\\Libraries\\MyOauth\\Google')) {
    /**
     * Google OAuth class.
     * 
     * @link http://usefulangle.com/post/9/google-login-api-with-php-curl Reference.
     * @link https://developers.google.com/identity/protocols/OpenIDConnect Reference.
     * @link https://developers.google.com/identity/protocols/OAuth2WebServer Reference.
     */
    class Google implements Interfaces\MyOAuthInterface
    {


        use \OKVOauth\App\AppTrait;


        /**
         * Verify code and get access token.
         * 
         * @since 1.7.9 Added argument `$code_verifier`.
         * @link https://developers.google.com/identity/protocols/oauth2/web-server#exchange-authorization-code Reference.
         * @param string $code The code got from Google.
         * @param string $redirect_uri Redirect URL.
         * @param string $code_verifier Optional PKCE code verifier.
         * @return mixed Return false on failure.
         */
        protected function getAccessToken($code, $redirect_uri, $code_verifier = '')
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            if (is_array($okv_oauth_options)) {
                if (
                    array_key_exists('google_login_enable', $okv_oauth_options) &&
                    array_key_exists('google_client_id', $okv_oauth_options) &&
                    array_key_exists('google_client_secret', $okv_oauth_options)
                ) {

                    $postData = 'code=' . rawurlencode($code) .
                        '&client_id=' . rawurlencode($okv_oauth_options['google_client_id']) .
                        '&client_secret=' . rawurlencode($okv_oauth_options['google_client_secret']) .
                        '&redirect_uri=' . rawurlencode($redirect_uri) .
                        '&grant_type=authorization_code';
                    if (is_string($code_verifier) && '' !== $code_verifier) {
                        $postData .= '&code_verifier=' . rawurlencode($code_verifier);
                    }

                    $remoteArgs = [
                        'headers' => 'Content-type: application/x-www-form-urlencoded',
                        'body' => $postData,
                    ];
                    unset($postData);
                    $response = wp_remote_post('https://oauth2.googleapis.com/token', $remoteArgs);
                    unset($remoteArgs);
                    $result = wp_remote_retrieve_body($response);
                    unset($response);
                    \OKVOauth\App\Libraries\Logger::writeLog('Google OAuth token result:' . PHP_EOL . $result);
                    $result = json_decode($result);

                    return $result;
                }
            }

            return false;
        }// getAccessToken


        /** phpcs:ignore Squiz.Commenting.FunctionComment.MissingParamTag
         * 
         * @link https://developers.google.com/identity/protocols/oauth2/web-server#creatingclient Reference.
         * @link https://developers.google.com/identity/protocols/oauth2/scopes Available scopes.
         * 
         * {@inheritDoc}
         */
        public function getAuthUrl($redirect_url)
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            if (is_array($okv_oauth_options)) {
                if (
                    array_key_exists('google_login_enable', $okv_oauth_options) &&
                    array_key_exists('google_client_id', $okv_oauth_options) &&
                    array_key_exists('google_client_secret', $okv_oauth_options)
                ) {
                    $stateParams = \OKVOauth\App\Libraries\OAuthState::create('google', $redirect_url);
                    $oauth_url = 'https://accounts.google.com/o/oauth2/v2/auth' .
                        '?client_id=' . rawurlencode($okv_oauth_options['google_client_id']) .
                        '&response_type=code' .
                        '&scope=' . rawurlencode('openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile') .
                        '&redirect_uri=' . rawurlencode($redirect_url) .
                        '&access_type=online' .
                        '&state=' . rawurlencode($stateParams['state']) .
                        '&code_challenge=' . rawurlencode($stateParams['code_challenge']) .
                        '&code_challenge_method=' . rawurlencode($stateParams['code_challenge_method']);
                    unset($stateParams);
                    if (isset($okv_oauth_options['google_auth_param_prompt']) && !empty($okv_oauth_options['google_auth_param_prompt'])) {
                        $oauth_url .= '&prompt=' . $okv_oauth_options['google_auth_param_prompt'];
                    }

                    if (isset($okv_oauth_options['google_auth_param_other']) && !empty($okv_oauth_options['google_auth_param_other'])) {
                        parse_str(str_replace('&amp;', '&', $okv_oauth_options['google_auth_param_other']), $other_params);
                        if (isset($other_params) && is_array($other_params)) {
                            $skip_param_names = ['client_id', 'response_type', 'scope', 'redirect_uri', 'access_type', 'state', 'prompt', 'code_challenge', 'code_challenge_method'];
                            foreach ($other_params as $name => $value) {
                                if (in_array(strtolower($name), $skip_param_names, true)) {
                                    unset($other_params[$name]);
                                }
                            }// endforeach;
                            unset($name, $value);

                            if (isset($other_params) && !empty($other_params)) {
                                $oauth_url .= '&' . http_build_query($other_params);
                            }
                        }
                        unset($other_params);
                    }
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
            return 'fa-brands fa-google fa-fw';
        }// getIconClasses


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7
         */
        public function getProviderName()
        {
            return __('Google', 'okv-oauth');
        }// getProviderName


        /**
         * Get user profile info.
         * 
         * @link https://developers.google.com/oauthplayground/ OAuth API endpoint playground.
         * @param string $access_token The access token got from Google.
         * @return object Return google result object.
         */
        protected function getUserProfileInfo($access_token)
        {
            $response = wp_remote_get('https://www.googleapis.com/oauth2/v2/userinfo?access_token=' . rawurlencode($access_token));
            $result = wp_remote_retrieve_body($response);
            unset($response);
            $result = json_decode($result);

            if (!is_object($result)) {
                return new \stdClass();
            }
            return $result;
        }// getUserProfileInfo


        /**
         * {@inheritDoc}
         */
        public function wpCheckEmailNotExists()
        {
            // OAuth callback is verified using a single-use, browser-bound state token and PKCE  
            // via OAuthState::verifyAndConsume() instead of a WordPress nonce (WP nonces are shared for logged-out users).
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from google, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = get_edit_user_link() . '?rdoauth=google';
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'google', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token) && isset($result->id_token)) {
                    $access_token = $result->access_token;
                    $id_token = $result->id_token;
                } elseif (isset($result->error) && is_scalar($result->error)) {
                    // there is errors from Google.
                    unset($access_token, $id_token);
                    return new \WP_Error('okv_oauth_invalid_oauth_settings', sprintf(\OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidoauthsettings'), $result->error));
                } else {
                    // invalid token.
                    unset($access_token, $id_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                if (isset($access_token) && isset($id_token)) {
                    $result = $this->validateTokenAndGetAttributes($access_token, $id_token);
                    if (isset($result['result']) && true === $result['result']) {
                        // if valid token
                        if (
                            isset($result['data']) &&
                            isset($result['data']->email) &&
                            isset($result['data']->email_verified) &&
                            'true' === $result['data']->email_verified &&
                            isset($result['profileInfo'])
                        ) {
                            // got user profile and email was verified.
                            $user = get_user_by('email', $result['data']->email);
                            if (false === $user && !is_wp_error($user)) {
                                // not found user by this email.
                                // success
                                return $result['data']->email;
                            } else {
                                // email is already exists.
                                unset($access_token, $id_token, $result, $user);
                                return new \WP_Error('okv_oauth_email_exists', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailalreadyinuse_tryanother'));
                            }
                        } else {
                            unset($access_token, $id_token, $result);
                            return new \WP_Error('okv_oauth_email_not_verified', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailnotverified'));
                        }
                    } else {
                        unset($access_token, $id_token, $result);
                        return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                    }
                    unset($result);
                }
            }// endif; there is no code and state from service provider.
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            return;// phpcs:ignore Squiz.PHP.NonExecutableCode.ReturnNotRequired
        }// wpCheckEmailNotExists


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpLoginWithGoogle()`
         */
        public function wpLoginUseOAuth()
        {
            $user = null;

            // OAuth callback is verified using a single-use, browser-bound state token and PKCE  
            // via OAuthState::verifyAndConsume() instead of a WordPress nonce (WP nonces are shared for logged-out users).
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from google, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = home_url('rd-oauth?rdoauth=google');
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'google', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token) && isset($result->id_token)) {
                    $access_token = $result->access_token;
                    $id_token = $result->id_token;
                } elseif (isset($result->error) && is_scalar($result->error)) {
                    // there is errors from Google.
                    unset($access_token, $id_token);
                    return new \WP_Error('okv_oauth_invalid_oauth_settings', sprintf(\OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidoauthsettings'), $result->error));
                } else {
                    // invalid token.
                    unset($access_token, $id_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }
                unset($result);

                if (isset($access_token) && isset($id_token)) {
                    $result = $this->validateTokenAndGetAttributes($access_token, $id_token);
                    if (isset($result['result']) && true === $result['result']) {
                        // if valid token
                        if (
                            isset($result['data']) &&
                            isset($result['data']->email) &&
                            isset($result['data']->email_verified) &&
                            'true' === $result['data']->email_verified &&
                            isset($result['profileInfo'])
                        ) {
                            // got user profile and email was verified.
                            $user = get_user_by('email', $result['data']->email);
                            if (false !== $user && !is_wp_error($user)) {
                                // found user by this email.
                                // keep $user because we will use it as return value.
                                // set token cookie.
                                setcookie('okv_oauth_google_tokens', wp_json_encode([$access_token, $id_token]), time()+(2 * DAY_IN_SECONDS), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '');
                                // complete.
                            } else {
                                // user was not found.
                                // in case that to create user instead, add the code here.
                                unset($access_token, $id_token, $result, $user);
                                return new \WP_Error('okv_oauth_user_notfound', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailnotfoundinwordpress'));
                            }
                        } else {
                            unset($access_token, $id_token, $result);
                            return new \WP_Error('okv_oauth_email_not_verified', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailnotverified'));
                        }
                    } else {
                        unset($access_token, $id_token, $result);
                        return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                    }
                    unset($result);
                }
                unset($access_token, $id_token);
            }// endif; there is no code and state from service provider.
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            return $user;
        }// wpLoginUseOAuth


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpLogoutWithGoogle()`
         */
        public function wpLogoutUseOAuth()
        {
            setcookie('okv_oauth_google_tokens', '', (time()-(365 * DAY_IN_SECONDS)), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '' );
        }// wpLogoutUseOAuth


        /**
         * {@inheritDoc}
         * 
         * @since 1.5.7 Renamed from `wpRegisterWithGoogle()`.
         * @return null|\WP_Error|array Same as inherited doc block but the array contain more key:
         *              `id_token`.
         */
        public function wpRegisterUseOAuth()
        {
            // OAuth callback is verified using a single-use, browser-bound state token and PKCE  
            // via OAuthState::verifyAndConsume() instead of a WordPress nonce (WP nonces are shared for logged-out users).
            // phpcs:disable WordPress.Security.NonceVerification.Recommended
            if (isset($_GET['code']) || isset($_GET['state'])) {
                // if get code querystring from google, authenticate and get token.
                $code = (isset($_GET['code']) && is_string($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '');
                $state = (isset($_GET['state']) && is_string($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '');
                $redirect_uri = home_url('rd-oauth?rdoauth_subpage=register&rdoauth=google');
                $stateData = \OKVOauth\App\Libraries\OAuthState::verifyAndConsume($state, 'google', $redirect_uri);
                if (false === $stateData || '' === $code) {
                    unset($code, $state, $redirect_uri, $stateData);
                    return new \WP_Error('okv_oauth_invalid_state', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }

                $result = $this->getAccessToken($code, $redirect_uri, $stateData['code_verifier']);
                unset($code, $state, $redirect_uri, $stateData);
                if (isset($result->access_token) && isset($result->id_token)) {
                    $access_token = $result->access_token;
                    $id_token = $result->id_token;
                } elseif (isset($result->error) && is_scalar($result->error)) {
                    unset($access_token, $id_token);
                    return new \WP_Error('okv_oauth_invalid_oauth_settings', sprintf(\OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidoauthsettings'), $result->error));
                } else {
                    unset($access_token, $id_token, $result);
                    return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                }
                unset($result);

                if (isset($access_token) && isset($id_token)) {
                    $result = $this->validateTokenAndGetAttributes($access_token, $id_token);
                    if (isset($result['result']) && true === $result['result']) {
                        // if validated token
                        if (
                            isset($result['data']) &&
                            isset($result['data']->email) &&
                            isset($result['data']->email_verified) &&
                            'true' === $result['data']->email_verified &&
                            isset($result['profileInfo'])
                        ) {
                            // got user profile and email was verified.
                            if (email_exists($result['data']->email) === false && username_exists($result['data']->email) === false) {
                                // if user that is using this email is NOT already exists (yay).
                                setcookie('okv_oauth_google_tokens', wp_json_encode([$access_token, $id_token]), time()+(2 * DAY_IN_SECONDS), '/', defined(COOKIE_DOMAIN) ? COOKIE_DOMAIN : '');
                                $output['access_token'] = $access_token;
                                $output['id_token'] = $id_token;
                                $output['email'] = $result['data']->email;
                                return $output;
                            } else {
                                unset($access_token, $id_token, $result);
                                return new \WP_Error('okv_oauth_email_already_inuse', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailalreadyinuse'));
                            }
                        } else {
                            unset($access_token, $id_token, $result);
                            return new \WP_Error('okv_oauth_email_not_verified', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('emailnotverified'));
                        }
                    } else {
                        unset($access_token, $id_token, $result);
                        return new \WP_Error('okv_oauth_invalid_token', \OKVOauth\App\Libraries\ErrorsCollection::getErrorMessage('invalidtoken'));
                    }
                    unset($result);
                }
                unset($access_token, $id_token);
            }// endif; there is code and state from service provider.
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            return null;
        }// wpRegisterUseOAuth


        /**
         * Validate token and get attributes.
         * 
         * @link https://developers.google.com/identity/protocols/oauth2/openid-connect#validatinganidtoken Reference.
         * @global array $okv_oauth_options
         * @param string $access_token The access token got from Google.
         * @param string $id_token The token ID got from Google.
         * @return array Return result in array.
         */
        protected function validateTokenAndGetAttributes($access_token, $id_token)
        {
            // get all options from setting config file.
            $this->getOptions();

            global $okv_oauth_options;

            $output = [];

            if (is_array($okv_oauth_options)) {
                if (
                    array_key_exists('google_login_enable', $okv_oauth_options) &&
                    array_key_exists('google_client_id', $okv_oauth_options) &&
                    array_key_exists('google_client_secret', $okv_oauth_options)
                ) {
                    $response = wp_remote_get('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($id_token));
                    $result = wp_remote_retrieve_body($response);
                    unset($response);
                    \OKVOauth\App\Libraries\Logger::writeLog('Google OAuth validate token: ' . PHP_EOL . $result);
                    $result = json_decode($result);

                    if (isset($result->error_description)) {
                        $output['result'] = false;
                    } elseif (
                        isset($result->iss) && strpos($result->iss, 'accounts.google.com') !== false &&
                        isset($result->aud) && $result->aud === $okv_oauth_options['google_client_id']
                    ) {
                        $output['result'] = true;
                        $output['data'] = $result;
                        $output['profileInfo'] = $this->getUserProfileInfo($access_token);
                        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
                        \OKVOauth\App\Libraries\Logger::writeLog('Google OAuth get attributes: ' . PHP_EOL . print_r($output['profileInfo'], true));
                    } else {
                        $output['result'] = false;
                    }

                    unset($result);
                }
            }

            return $output;
        }// validateTokenAndGetAttributes


    }//Google
}
