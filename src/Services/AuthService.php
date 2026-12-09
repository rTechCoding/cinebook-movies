<?php
declare(strict_types=1);

namespace CineBook\Services;

use CineBook\Core\Database;
use CineBook\Core\HttpClient;
use CineBook\Core\Response;
use CineBook\Core\Security;
use CineBook\Core\Validator;
use PDO;

class AuthService
{
    public static function currentUserId(): ?int
    {
        Security::startSession();
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function currentUser(): ?array
    {
        $userId = self::currentUserId();
        if ($userId === null) {
            return null;
        }
        return self::getUserById($userId);
    }

    public static function requireUser(): array
    {
        $user = self::currentUser();
        if ($user === null) {
            Response::error('Authentication required. Please log in to continue.', 401, 'UNAUTHORIZED');
        }
        if ($user['status'] !== 'active') {
            self::logout();
            Response::error('Your account is currently ' . $user['status'] . '.', 403, 'ACCOUNT_INACTIVE');
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireUser();
        if (!in_array($user['role'], ['admin', 'moderator'], true)) {
            Response::error('Administrator access required.', 403, 'FORBIDDEN');
        }
        return $user;
    }

    public static function getUserById(int $userId): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('
            SELECT u.id, u.username, u.email, u.role, u.status, u.email_verified, u.last_login_at, u.created_at,
                   p.full_name, p.avatar_url, p.bio, p.location, p.favorite_quote, p.website_url,
                   pref.theme, pref.preferred_language, pref.favorite_movie_genres, pref.favorite_book_categories,
                   pref.favorite_authors, pref.reduced_motion, pref.email_notifications
            FROM users u
            LEFT JOIN user_profiles p ON p.user_id = u.id
            LEFT JOIN user_preferences pref ON pref.user_id = u.id
            WHERE u.id = ?
        ');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['email_verified'] = (bool) $row['email_verified'];
        $row['reduced_motion'] = (bool) ($row['reduced_motion'] ?? false);
        $row['email_notifications'] = (bool) ($row['email_notifications'] ?? true);
        $row['favorite_movie_genres'] = self::decodeJsonList($row['favorite_movie_genres'] ?? null);
        $row['favorite_book_categories'] = self::decodeJsonList($row['favorite_book_categories'] ?? null);
        $row['favorite_authors'] = self::decodeJsonList($row['favorite_authors'] ?? null);
        return $row;
    }

    public static function register(array $input): array
    {
        if (SettingsHelper::get('enable_registration', '1') !== '1') {
            Response::error('New user registrations are currently disabled by the administrator.', 403, 'REGISTRATION_DISABLED');
        }

        $missing = Validator::requireFields($input, ['username', 'email', 'password']);
        if (!empty($missing)) {
            Response::error('Please fill in all required fields: ' . implode(', ', $missing), 422, 'VALIDATION_ERROR');
        }

        $username = trim((string) $input['username']);
        $email = strtolower(trim((string) $input['email']));
        $password = (string) $input['password'];
        $fullName = Security::cleanText((string) ($input['full_name'] ?? $username), 120);

        if (!Validator::username($username)) {
            Response::error('Username must be 3-32 characters (letters, numbers, underscores only).', 422, 'INVALID_USERNAME');
        }
        if (!Validator::email($email)) {
            Response::error('Please enter a valid email address.', 422, 'INVALID_EMAIL');
        }
        if (($pwErr = Validator::strongPassword($password)) !== null) {
            Response::error($pwErr, 422, 'WEAK_PASSWORD');
        }

        $pdo = Database::pdo();
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ?');
        $chk->execute([$email, $username]);
        if ($chk->fetch()) {
            Response::error('An account with that email or username already exists.', 409, 'DUPLICATE_ACCOUNT');
        }

        $verifyToken = bin2hex(random_bytes(24));
        $now = Database::nowUtc();
        $hash = Security::hashPassword($password);

        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT INTO users (username, email, password_hash, role, status, email_verified, email_verify_token, last_login_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$username, $email, $hash, 'user', 'active', 0, $verifyToken, $now, $now, $now]);
            $userId = (int) $pdo->lastInsertId();

            $insProf = $pdo->prepare('INSERT INTO user_profiles (user_id, full_name, created_at, updated_at) VALUES (?, ?, ?, ?)');
            $insProf->execute([$userId, $fullName, $now, $now]);

            $insPref = $pdo->prepare('INSERT INTO user_preferences (user_id, theme, preferred_language, updated_at) VALUES (?, ?, ?, ?)');
            $insPref->execute([$userId, 'light', 'en', $now]);

            $insNotif = $pdo->prepare('INSERT INTO notifications (user_id, type, title, message, link, created_at) VALUES (?, ?, ?, ?, ?, ?)');
            $insNotif->execute([
                $userId,
                'welcome',
                'Welcome to CineBook!',
                'Verify your email from Profile Settings and start curating your movies and reading lists.',
                '/settings',
                $now,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            Response::error('Unable to create account right now.', 500, 'DB_ERROR');
        }

        self::establishSession($userId);

        return [
            'user' => self::getUserById($userId),
            'verification_token' => APP_ENV === 'local' ? $verifyToken : null,
            'verification_url' => APP_ENV === 'local' ? ('/verify-email?token=' . $verifyToken) : null,
        ];
    }

    public static function login(array $input): array
    {
        $missing = Validator::requireFields($input, ['identifier', 'password']);
        if (!empty($missing)) {
            Response::error('Please enter your email/username and password.', 422, 'VALIDATION_ERROR');
        }

        $identifier = strtolower(trim((string) $input['identifier']));
        $password = (string) $input['password'];

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id, password_hash, status FROM users WHERE LOWER(email) = ? OR LOWER(username) = ? LIMIT 1');
        $stmt->execute([$identifier, $identifier]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || empty($row['password_hash']) || !Security::verifyPassword($password, (string) $row['password_hash'])) {
            Response::error('Invalid credentials. Please check your email/username and password.', 401, 'INVALID_CREDENTIALS');
        }

        if ($row['status'] !== 'active') {
            Response::error('Your account is currently ' . $row['status'] . '. Contact support for assistance.', 403, 'ACCOUNT_INACTIVE');
        }

        $userId = (int) $row['id'];
        $upd = $pdo->prepare('UPDATE users SET last_login_at = ?, updated_at = ? WHERE id = ?');
        $now = Database::nowUtc();
        $upd->execute([$now, $now, $userId]);

        self::establishSession($userId);

        return [
            'user' => self::getUserById($userId),
        ];
    }

    public static function googleSignIn(array $input): array
    {
        if (GOOGLE_CLIENT_ID === '') {
            Response::error('Google Sign-In is not configured on this server.', 400, 'GOOGLE_OAUTH_DISABLED');
        }
        $idToken = trim((string) ($input['credential'] ?? ''));
        if ($idToken === '') {
            Response::error('Missing Google credential token.', 422, 'VALIDATION_ERROR');
        }

        $res = HttpClient::getJson('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
        if (!$res['ok'] || empty($res['data']['sub']) || ($res['data']['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
            Response::error('Google authentication token could not be verified.', 401, 'GOOGLE_VERIFY_FAILED');
        }

        $googleId = (string) $res['data']['sub'];
        $email = strtolower((string) ($res['data']['email'] ?? ''));
        $name = Security::cleanText((string) ($res['data']['name'] ?? 'CineBook User'), 120);
        $avatar = Security::sanitizeUrl((string) ($res['data']['picture'] ?? ''));

        if (!Validator::email($email)) {
            Response::error('Google account did not provide a valid email address.', 422, 'INVALID_EMAIL');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id, status FROM users WHERE google_id = ? OR LOWER(email) = ? LIMIT 1');
        $stmt->execute([$googleId, $email]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        $now = Database::nowUtc();

        if ($existing) {
            if ($existing['status'] !== 'active') {
                Response::error('Account is ' . $existing['status'], 403, 'ACCOUNT_INACTIVE');
            }
            $userId = (int) $existing['id'];
            $pdo->prepare('UPDATE users SET google_id = COALESCE(google_id, ?), email_verified = 1, last_login_at = ?, updated_at = ? WHERE id = ?')
                ->execute([$googleId, $now, $now, $userId]);
        } else {
            $baseUser = preg_replace('/[^a-zA-Z0-9_]/', '_', explode('@', $email)[0]) ?: 'reader';
            $username = substr($baseUser, 0, 24) . '_' . random_int(100, 999);
            $pdo->beginTransaction();
            try {
                $pdo->prepare('INSERT INTO users (username, email, google_id, role, status, email_verified, last_login_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$username, $email, $googleId, 'user', 'active', 1, $now, $now, $now]);
                $userId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO user_profiles (user_id, full_name, avatar_url, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$userId, $name, $avatar, $now, $now]);
                $pdo->prepare('INSERT INTO user_preferences (user_id, theme, preferred_language, updated_at) VALUES (?, ?, ?, ?)')
                    ->execute([$userId, 'light', 'en', $now]);
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                Response::error('Failed to complete Google sign-in.', 500, 'DB_ERROR');
            }
        }

        self::establishSession($userId);
        return ['user' => self::getUserById($userId)];
    }

    public static function logout(): void
    {
        Security::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function verifyEmail(string $token): void
    {
        $token = trim($token);
        if ($token === '') {
            Response::error('Verification token is required.', 422, 'VALIDATION_ERROR');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email_verify_token = ? LIMIT 1');
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            Response::error('Verification link is invalid or already used.', 404, 'INVALID_TOKEN');
        }
        $pdo->prepare('UPDATE users SET email_verified = 1, email_verify_token = NULL, updated_at = ? WHERE id = ?')
            ->execute([Database::nowUtc(), (int) $row['id']]);
    }

    public static function requestPasswordReset(string $email): array
    {
        $email = strtolower(trim($email));
        if (!Validator::email($email)) {
            Response::error('Please enter a valid email address.', 422, 'INVALID_EMAIL');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return [
                'sent' => true,
                'reset_token' => null,
            ];
        }

        $token = bin2hex(random_bytes(24));
        $expires = gmdate('Y-m-d H:i:s', time() + 3600);
        $pdo->prepare('UPDATE users SET password_reset_token = ?, password_reset_expires = ?, updated_at = ? WHERE id = ?')
            ->execute([$token, $expires, Database::nowUtc(), (int) $row['id']]);

        return [
            'sent' => true,
            'reset_token' => APP_ENV === 'local' ? $token : null,
            'reset_url' => APP_ENV === 'local' ? ('/reset-password?token=' . $token) : null,
        ];
    }

    public static function resetPassword(string $token, string $newPassword): void
    {
        $token = trim($token);
        if ($token === '') {
            Response::error('Reset token is required.', 422, 'VALIDATION_ERROR');
        }
        if (($pwErr = Validator::strongPassword($newPassword)) !== null) {
            Response::error($pwErr, 422, 'WEAK_PASSWORD');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT id, password_reset_expires FROM users WHERE password_reset_token = ? LIMIT 1');
        $stmt->execute([$token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || empty($row['password_reset_expires']) || strtotime((string) $row['password_reset_expires'] . ' UTC') < time()) {
            Response::error('Password reset token is invalid or has expired.', 400, 'INVALID_RESET_TOKEN');
        }

        $hash = Security::hashPassword($newPassword);
        $pdo->prepare('UPDATE users SET password_hash = ?, password_reset_token = NULL, password_reset_expires = NULL, updated_at = ? WHERE id = ?')
            ->execute([$hash, Database::nowUtc(), (int) $row['id']]);
    }

    public static function updateProfile(int $userId, array $input): array
    {
        $pdo = Database::pdo();
        $now = Database::nowUtc();

        $fullName = Security::cleanText((string) ($input['full_name'] ?? ''), 120);
        $bio = Security::cleanText((string) ($input['bio'] ?? ''), 1000);
        $location = Security::cleanText((string) ($input['location'] ?? ''), 120);
        $quote = Security::cleanText((string) ($input['favorite_quote'] ?? ''), 255);
        $avatar = Security::sanitizeUrl($input['avatar_url'] ?? null);
        $website = Security::sanitizeUrl($input['website_url'] ?? null);

        $stmt = $pdo->prepare('UPDATE user_profiles SET full_name = ?, bio = ?, location = ?, favorite_quote = ?, avatar_url = ?, website_url = ?, updated_at = ? WHERE user_id = ?');
        $stmt->execute([$fullName, $bio, $location, $quote, $avatar, $website, $now, $userId]);

        return self::getUserById($userId);
    }

    public static function updatePreferences(int $userId, array $input): array
    {
        $pdo = Database::pdo();
        $now = Database::nowUtc();
        $rawTheme = $input['theme'] ?? 'light';
        $theme = in_array($rawTheme, ['dark', 'light'], true) ? $rawTheme : 'light';
        $lang = preg_replace('/[^a-zA-Z\-]/', '', (string) ($input['preferred_language'] ?? 'en')) ?: 'en';
        $reducedMotion = !empty($input['reduced_motion']) ? 1 : 0;
        $emailNotif = !isset($input['email_notifications']) || !empty($input['email_notifications']) ? 1 : 0;

        $movieGenres = json_encode(array_values(array_slice(array_filter(array_map('strval', (array) ($input['favorite_movie_genres'] ?? []))), 0, 12)));
        $bookCats = json_encode(array_values(array_slice(array_filter(array_map('strval', (array) ($input['favorite_book_categories'] ?? []))), 0, 12)));
        $authors = json_encode(array_values(array_slice(array_filter(array_map('strval', (array) ($input['favorite_authors'] ?? []))), 0, 12)));

        $stmt = $pdo->prepare('UPDATE user_preferences SET theme = ?, preferred_language = ?, favorite_movie_genres = ?, favorite_book_categories = ?, favorite_authors = ?, reduced_motion = ?, email_notifications = ?, updated_at = ? WHERE user_id = ?');
        $stmt->execute([$theme, $lang, $movieGenres, $bookCats, $authors, $reducedMotion, $emailNotif, $now, $userId]);

        return self::getUserById($userId);
    }

    public static function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        if (($err = Validator::strongPassword($newPassword)) !== null) {
            Response::error($err, 422, 'WEAK_PASSWORD');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            Response::error('User not found.', 404, 'NOT_FOUND');
        }
        if (!empty($row['password_hash']) && !Security::verifyPassword($currentPassword, (string) $row['password_hash'])) {
            Response::error('Current password is incorrect.', 401, 'INVALID_PASSWORD');
        }
        $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([Security::hashPassword($newPassword), Database::nowUtc(), $userId]);
    }

    private static function establishSession(int $userId): void
    {
        Security::startSession();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    private static function decodeJsonList(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }
        $arr = json_decode($json, true);
        return is_array($arr) ? $arr : [];
    }
}
