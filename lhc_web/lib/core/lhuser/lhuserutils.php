<?php

class erLhcoreClassUserUtils
{
    /**
     * Validates redirect path taken from user input (e.g. login "r" parameter).
     * Ensures the value is a relative path inside the application and can not be used
     * as an open redirect (absolute URL, protocol relative URL, backslashes, path traversal).
     *
     * @param mixed $path
     * @return bool
     */
    public static function isValidRedirectPath($path)
    {
        if (!is_string($path) || $path === '') {
            return false;
        }

        // Browsers treat %2e%2e%2f as "../", decode a few times before validating
        for ($i = 0; $i < 3; $i++) {
            $decoded = rawurldecode($path);
            if ($decoded === $path) {
                break;
            }
            $path = $decoded;
        }

        // Control characters, whitespace and backslashes never belong to a valid internal path
        if (preg_match('/[\x00-\x20\x7F\\\\]/', $path)) {
            return false;
        }

        // Absolute URL (http://, javascript:, data:, ...) or protocol relative URL (//host)
        if (preg_match('#^[^/?\#]*:#', $path) || strpos($path, '//') === 0) {
            return false;
        }

        // Path traversal above the base URL
        $depth = 0;
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if (--$depth < 0) {
                    return false;
                }
            } else {
                $depth++;
            }
        }

        return true;
    }

    /**
     * CSRF protection for back-office endpoints that change state on GET or are
     * called by compiled bundles which do not send the CSRF token.
     *
     * Browsers send Fetch Metadata (Sec-Fetch-Site) on every request: anything
     * other than same-origin (or "none", a URL the operator opened directly) is
     * cross-site. Older browsers fall back to the Origin and Referer hosts.
     * Requests without any of these headers (API clients, curl) carry no
     * browser cookies by accident and are allowed.
     */
    public static function isCrossSiteRequest(array $server = null)
    {
        $server = $server === null ? $_SERVER : $server;

        if (isset($server['HTTP_SEC_FETCH_SITE']) && $server['HTTP_SEC_FETCH_SITE'] !== '') {
            return !in_array(strtolower((string)$server['HTTP_SEC_FETCH_SITE']), array('same-origin', 'none'), true);
        }

        $ownHost = strtolower(preg_replace('/:\d+$/', '', (string)(isset($server['HTTP_HOST']) ? $server['HTTP_HOST'] : '')));

        foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {
            if (!empty($server[$header]) && $server[$header] !== 'null') {
                $host = parse_url((string)$server[$header], PHP_URL_HOST);
                return !is_string($host) || $ownHost === '' || strtolower($host) !== $ownHost;
            }
        }

        // An opaque origin ("null", sandboxed frames and some redirects) is never ours.
        return isset($server['HTTP_ORIGIN']) && $server['HTTP_ORIGIN'] === 'null';
    }

    /**
     * Stops the request with 403 when it comes from another site.
     */
    public static function denyCrossSiteRequest()
    {
        if (self::isCrossSiteRequest()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Cross-site request refused';
            exit;
        }
    }

    /**
     * Marks an autologin link nonce as used. Returns false when the nonce was
     * already consumed, so a leaked link (logs, history, Referer) cannot be
     * replayed until it expires. Used nonces are kept until the link's own
     * expiry and pruned afterwards.
     */
    public static function consumeAutologinNonce($userId, $nonce, $expiresAt)
    {
        $userId = (int)$userId;
        $identifier = 'autologin_nonce_' . substr(hash('sha256', (string)$nonce), 0, 32);

        $db = ezcDbInstance::get();
        $db->beginTransaction();

        try {
            // Serialises concurrent use of links for the same operator.
            $stmt = $db->prepare('SELECT `id` FROM `lh_users` WHERE `id` = :id FOR UPDATE');
            $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $db->prepare('SELECT COUNT(*) FROM `lh_users_setting` WHERE `user_id` = :user_id AND `identifier` = :identifier');
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':identifier', $identifier, PDO::PARAM_STR);
            $stmt->execute();

            if ((int)$stmt->fetchColumn() > 0) {
                $db->rollback();
                return false;
            }

            $stmt = $db->prepare("DELETE FROM `lh_users_setting` WHERE `user_id` = :user_id AND `identifier` LIKE 'autologin\\_nonce\\_%' AND CAST(`value` AS UNSIGNED) < :now");
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':now', time(), PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $db->prepare('INSERT INTO `lh_users_setting` (`user_id`, `identifier`, `value`) VALUES (:user_id, :identifier, :value)');
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':identifier', $identifier, PDO::PARAM_STR);
            $stmt->bindValue(':value', (string)(int)$expiresAt, PDO::PARAM_STR);
            $stmt->execute();

            $db->commit();
        } catch (Exception $e) {
            $db->rollback();
            throw $e;
        }

        return true;
    }

    /**
     * Autologin links are signed with this secret, so whoever knows it can log in as any operator.
     * The value every installation starts with is public.
     */
    public static function isAutologinSecretValid($secret)
    {
        return is_string($secret) && strlen($secret) >= 10 && $secret !== 'please_change_me';
    }

    /**
     * Username and password login of the legacy XML API. Same brute-force lock, failed login log and
     * account disabling as the login form.
     *
     * @param mixed $username
     * @param mixed $password
     * @return bool
     */
    public static function authenticateXmlApi($username, $password)
    {
        $username = is_string($username) ? trim($username) : '';
        $password = is_string($password) ? $password : '';

        if ($username === '' || $password === '') {
            return false;
        }

        $ip = erLhcoreClassIPDetect::getIP();
        $retryAfter = erLhcoreClassLoginThrottle::getRetryAfter($ip, $username);

        if ($retryAfter > 0) {
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            return false;
        }

        if (erLhcoreClassUser::instance()->authenticate($username, $password)) {
            erLhcoreClassLoginThrottle::recordSuccess($ip, $username);
            return true;
        }

        $user = erLhcoreClassModelUser::findOne(array('filterlor' => array('username' => array($username), 'email' => array($username))));

        if ($user instanceof erLhcoreClassModelUser) {
            erLhcoreClassModelUserLogin::logUserAction(array(
                'type' => erLhcoreClassModelUserLogin::TYPE_LOGIN_ATTEMPT,
                'user_id' => $user->id,
                'msg' => erTranslationClassLhTranslation::getInstance()->getTranslation('user/login','Failed login. XML_CHECK_LOGIN')
            ));

            erLhcoreClassModelUserLogin::disableIfRequired($user);
        }

        erLhcoreClassLoginThrottle::recordFailure($ip, $username);

        return false;
    }

    public static function updateStats($userlist)
    {
        $remap = array();
        
        if (!empty($userlist)) {
            $db = ezcDbInstance::get();
            $sql = "SELECT distinct user_id, active_chats, pending_chats, inactive_chats FROM lh_userdep WHERE user_id IN (" . implode(',', array_keys($userlist)) . ')';
            $stmt = $db->prepare($sql);
            $stmt->execute();

            $stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($stats as $stat) {
                $remap[$stat['user_id']] = array(
                    'ac' => $stat['active_chats'],
                    'pc' => $stat['pending_chats'],
                    'ic' => $stat['inactive_chats'],
                    'acrt' => erLhcoreClassModelChat::getCount(array(
                        'filter' => array(
                            'user_id' => $stat['user_id'],
                            'status' => 1
                        )
                    ))
                );
            }
        }
        
        return $remap;
    }
}

?>