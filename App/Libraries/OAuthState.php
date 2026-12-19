<?php
/**
 * OAuth state and PKCE helper.
 *
 * @package okv-oauth
 * @since 1.7.9
 */


namespace OKVOauth\App\Libraries;


if (!defined('ABSPATH')) {
    exit();
}


if (!class_exists('\\OKVOauth\\App\\Libraries\\OAuthState')) {
    /**
     * Manages browser-bound OAuth `state` tokens and PKCE `code_verifier` / `code_challenge` pairs.
     * 
     * @since 1.7.9
     */
    class OAuthState
    {


        /**
         * Cookie name storing the per-browser random state binding token.
         *
         * @var string
         */
        const COOKIE_NAME = 'okv_oauth_state_token';


        /**
         * Transient key prefix for stored OAuth state and PKCE payloads.
         *
         * @var string
         */
        const TRANSIENT_PREFIX = 'okv_oauth_st_';


        /**
         * Lifetime in seconds for OAuth state cookie and transient.
         *
         * @var int
         */
        const STATE_TTL = 600;


        /**
         * Cached browser token for the current PHP request.
         *
         * @var string|null
         */
        protected static $requestBrowserToken = null;


        /**
         * Base64url encode binary or ASCII data without padding.
         *
         * @param string $data Raw data to encode.
         * @return string Base64url-encoded string.
         */
        public static function base64UrlEncode($data)
        {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
            return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        }// base64UrlEncode


        /**
         * Build the transient key bound to both the browser cookie token and OAuth state.
         *
         * @param string $browserToken Browser cookie token.
         * @param string $state OAuth state value.
         * @return string Transient key.
         */
        protected static function buildTransientKey($browserToken, $state)
        {
            return self::TRANSIENT_PREFIX . substr(hash('sha256', $browserToken . '|' . $state), 0, 32);
        }// buildTransientKey


        /**
         * Clear the browser state binding cookie and current-request cache.
         */
        public static function clearBrowserTokenCookie()
        {
            self::$requestBrowserToken = '';
            self::sendCookieHeader('', time() - HOUR_IN_SECONDS);
        }// clearBrowserTokenCookie


        /**
         * Create and persist a new browser-bound OAuth state and PKCE verifier/challenge pair.
         *
         * @param string $provider OAuth provider key (e.g. 'google', 'linenaver', 'facebook').
         * @param string $redirectUri Exact callback redirect URI for this flow.
         * @return array Associative array containing `state`, `code_verifier`, `code_challenge`, and `code_challenge_method`.
         */
        public static function create($provider, $redirectUri)
        {
            $browserToken = self::ensureBrowserTokenCookie();
            $state = self::generateRandomToken(32);
            $codeVerifier = self::generateRandomToken(48);
            $codeChallenge = self::generateCodeChallenge($codeVerifier);
            $transientKey = self::buildTransientKey($browserToken, $state);

            $payload = [
                'state' => $state,
                'browser_token_hash' => hash('sha256', $browserToken),
                'code_verifier' => $codeVerifier,
                'provider' => (string) $provider,
                'redirect_uri' => (string) $redirectUri,
            ];
            set_transient($transientKey, $payload, self::STATE_TTL);

            return [
                'state' => $state,
                'code_verifier' => $codeVerifier,
                'code_challenge' => $codeChallenge,
                'code_challenge_method' => 'S256',
            ];
        }// create


        /**
         * Ensure the current browser has a short-lived HttpOnly, SameSite=Lax state binding cookie.
         *
         * @return string The browser binding token.
         */
        public static function ensureBrowserTokenCookie()
        {
            $token = self::getBrowserTokenFromCookie();
            if ('' === $token) {
                $token = self::generateRandomToken(32);
                self::$requestBrowserToken = $token;
            }

            self::sendCookieHeader($token, time() + self::STATE_TTL);

            return $token;
        }// ensureBrowserTokenCookie


        /**
         * Derive an RFC 7636 S256 PKCE code challenge from a code verifier.
         *
         * @param string $codeVerifier The PKCE code verifier.
         * @return string Base64url-encoded SHA-256 hash of the verifier.
         */
        public static function generateCodeChallenge($codeVerifier)
        {
            return self::base64UrlEncode(hash('sha256', (string) $codeVerifier, true));
        }// generateCodeChallenge


        /**
         * Generate a cryptographically random URL-safe token.
         *
         * @param int $byteLength Number of random bytes to generate.
         * @return string URL-safe random string.
         */
        public static function generateRandomToken($byteLength = 32)
        {
            $byteLength = max(16, intval($byteLength));
            if (function_exists('random_bytes')) {
                try {
                    return self::base64UrlEncode(random_bytes($byteLength));
                } catch (\Exception $e) {
                    // Fall back to wp_generate_password() below.
                    unset($e);
                }
            }

            $passwordLength = max(43, intval(ceil($byteLength * 4 / 3)));
            return wp_generate_password($passwordLength, false, false);
        }// generateRandomToken


        /**
         * Get allowed OAuth provider hosts for safe redirection.
         *
         * @return array List of allowed OAuth authorization hostnames.
         */
        public static function getAllowedRedirectHosts()
        {
            return [
                'accounts.google.com',
                'access.line.me',
                'www.facebook.com',
            ];
        }// getAllowedRedirectHosts


        /**
         * Read and validate the browser state binding token from the request cookie or in-request cache.
         *
         * @return string Valid browser token, or empty string if absent or invalid.
         */
        protected static function getBrowserTokenFromCookie()
        {
            if (null !== self::$requestBrowserToken) {
                return self::$requestBrowserToken;
            }

            if (isset($_COOKIE[self::COOKIE_NAME]) && is_string($_COOKIE[self::COOKIE_NAME])) {
                $token = sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE_NAME]));
                if (1 === preg_match('/^[A-Za-z0-9\-_]{32,128}$/', $token)) {
                    return $token;
                }
            }

            return '';
        }// getBrowserTokenFromCookie


        /**
         * Redirect safely to an allowed OAuth provider authorization URL with no-cache headers.
         *
         * @param string $authUrl Full OAuth provider authorization URL.
         */
        public static function redirectToProvider($authUrl)
        {
            $allowedHosts = self::getAllowedRedirectHosts();
            $allowOAuthHost = function ($hosts) use ($allowedHosts) {
                return array_merge($hosts, $allowedHosts);
            };

            nocache_headers();
            add_filter('allowed_redirect_hosts', $allowOAuthHost);
            wp_safe_redirect($authUrl);
            remove_filter('allowed_redirect_hosts', $allowOAuthHost);
            exit;
        }// redirectToProvider


        /**
         * Reset the in-request browser token cache.
         */
        public static function resetRequestCache()
        {
            self::$requestBrowserToken = null;
        }// resetRequestCache


        /**
         * Send the browser state cookie header with HttpOnly and SameSite=Lax attributes.
         *
         * Uses a raw Set-Cookie header for compatibility with PHP 5.4+.
         *
         * @param string $value Cookie value.
         * @param int $expires Unix timestamp for cookie expiration.
         * @return bool True if the header was sent, false if headers were already sent.
         */
        protected static function sendCookieHeader($value, $expires)
        {
            if (headers_sent()) {
                return false;
            }

            $expires = intval($expires);
            $maxAge = max(0, $expires - time());
            $cookieParts = [
                self::COOKIE_NAME . '=' . rawurlencode((string) $value),
                'Expires=' . gmdate('D, d M Y H:i:s', $expires) . ' GMT',
                'Max-Age=' . $maxAge,
                'Path=/',
            ];

            if (defined('COOKIE_DOMAIN') && is_string(COOKIE_DOMAIN) && '' !== COOKIE_DOMAIN) {
                $cookieParts[] = 'Domain=' . COOKIE_DOMAIN;
            }

            if (is_ssl()) {
                $cookieParts[] = 'Secure';
            }

            $cookieParts[] = 'HttpOnly';
            $cookieParts[] = 'SameSite=Lax';

            header('Set-Cookie: ' . implode('; ', $cookieParts), false);

            return true;
        }// sendCookieHeader


        /**
         * Verify an OAuth callback state against the browser cookie and transient, then delete it (single-use).
         *
         * @param string $returnedState The `state` query parameter returned by the OAuth provider.
         * @param string $provider Expected OAuth provider key (e.g. 'google', 'linenaver', 'facebook').
         * @param string $expectedRedirectUri Expected callback redirect URI for this flow.
         * @return array|false Return the stored payload (including `code_verifier`) on success, or `false` on failure.
         */
        public static function verifyAndConsume($returnedState, $provider, $expectedRedirectUri)
        {
            if (!is_string($returnedState) || '' === $returnedState) {
                return false;
            }

            $browserToken = self::getBrowserTokenFromCookie();
            if ('' === $browserToken) {
                return false;
            }

            $transientKey = self::buildTransientKey($browserToken, $returnedState);
            $stored = get_transient($transientKey);
            if (false === $stored || !is_array($stored)) {
                return false;
            }

            // Delete immediately after lookup so the state cannot be reused.
            delete_transient($transientKey);
            self::clearBrowserTokenCookie();

            if (
                !isset(
                    $stored['state'],
                    $stored['browser_token_hash'],
                    $stored['code_verifier'],
                    $stored['provider'],
                    $stored['redirect_uri']
                )
            ) {
                return false;
            }

            if (!is_string($stored['state']) || !hash_equals($stored['state'], $returnedState)) {
                return false;
            }

            if (!is_string($stored['browser_token_hash']) || !hash_equals($stored['browser_token_hash'], hash('sha256', $browserToken))) {
                return false;
            }

            if ((string) $provider !== $stored['provider']) {
                return false;
            }

            if ((string) $expectedRedirectUri !== $stored['redirect_uri']) {
                return false;
            }

            if (!is_string($stored['code_verifier']) || '' === $stored['code_verifier']) {
                return false;
            }

            return $stored;
        }// verifyAndConsume


    }// OAuthState
}
