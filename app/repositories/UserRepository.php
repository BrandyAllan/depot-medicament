<?php

namespace app\repositories;

use PDO;

class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, full_name, email, role, is_active, created_at
             FROM users
             ORDER BY full_name'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(
        string $name,
        string $email,
        string $passwordHash,
        string $role
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role)
             VALUES (?, ?, ?, ?)'
        );

        $stmt->execute([$name, $email, $passwordHash, $role]);
    }

    public function updateRole(int $id, string $role): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET role = ? WHERE id = ?'
        );

        $stmt->execute([$role, $id]);

        return $stmt->rowCount() > 0;
    }

    public function toggleActive(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET is_active = CASE is_active WHEN 1 THEN 0 ELSE 1 END
             WHERE id = ?'
        );

        $stmt->execute([$id]);

        return $stmt->rowCount() > 0;
    }

    public function findActiveByEmail(string $email): array|false
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, email_verified_at, pending_email
             FROM users
             WHERE email = ? COLLATE NOCASE
               AND is_active = 1
             LIMIT 1'
        );

        $stmt->execute([$email]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function emailIsAvailable(string $email, ?int $exceptUserId = null): bool
    {
        $stmt = $exceptUserId === null
            ? $this->pdo->prepare('SELECT 1 FROM users WHERE email = ? COLLATE NOCASE LIMIT 1')
            : $this->pdo->prepare('SELECT 1 FROM users WHERE email = ? COLLATE NOCASE AND id <> ? LIMIT 1');

        $exceptUserId === null
            ? $stmt->execute([$email])
            : $stmt->execute([$email, $exceptUserId]);

        return !$stmt->fetchColumn();
    }

    public function cleanupOldEmailVerifications(): void
    {
        $this->pdo->exec(
            "DELETE FROM email_verifications
             WHERE expires_at < datetime('now', '-2 days')
                OR used_at IS NOT NULL"
        );
    }

    public function createEmailVerification(
        int $userId,
        string $targetEmail,
        string $purpose,
        string $tokenHash,
        string $expiresAt
    ): void {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                'UPDATE email_verifications
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE user_id = ? AND purpose = ? AND used_at IS NULL'
            );
            $stmt->execute([$userId, $purpose]);

            $stmt = $this->pdo->prepare(
                'INSERT INTO email_verifications
                    (user_id, target_email, purpose, token_hash, expires_at)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $targetEmail, $purpose, $tokenHash, $expiresAt]);

            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function hasValidEmailVerification(string $tokenHash): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1
             FROM email_verifications
             WHERE token_hash = ?
               AND used_at IS NULL
               AND expires_at > CURRENT_TIMESTAMP
             LIMIT 1"
        );
        $stmt->execute([$tokenHash]);

        return (bool) $stmt->fetchColumn();
    }

    public function consumeEmailVerification(string $tokenHash): bool
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                "SELECT id, user_id, target_email, purpose
                 FROM email_verifications
                 WHERE token_hash = ?
                   AND used_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP
                 LIMIT 1"
            );
            $stmt->execute([$tokenHash]);
            $verification = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$verification) {
                $this->pdo->rollBack();
                return false;
            }

            $userId = (int) $verification['user_id'];
            $targetEmail = (string) $verification['target_email'];

            if (!$this->emailIsAvailable($targetEmail, $userId)) {
                $this->pdo->rollBack();
                return false;
            }

            $stmt = $this->pdo->prepare(
                "UPDATE email_verifications
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND used_at IS NULL AND expires_at > CURRENT_TIMESTAMP"
            );
            $stmt->execute([(int) $verification['id']]);
            if ($stmt->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            if ($verification['purpose'] === 'register') {
                $stmt = $this->pdo->prepare(
                    'UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE id = ? AND is_active = 1'
                );
                $stmt->execute([$userId]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE users
                     SET email = ?, pending_email = NULL, email_verified_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND is_active = 1'
                );
                $stmt->execute([$targetEmail, $userId]);
            }

            if ($stmt->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $stmt = $this->pdo->prepare(
                'UPDATE email_verifications
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE user_id = ? AND purpose = ? AND used_at IS NULL'
            );
            $stmt->execute([$userId, $verification['purpose']]);

            $this->pdo->commit();
            return true;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }


    public function cleanupOldPasswordResetRequests(): void
    {
        $this->pdo->exec(
            "DELETE FROM password_reset_requests
             WHERE requested_at < datetime('now', '-2 days')"
        );

        $this->pdo->exec(
            "DELETE FROM password_resets
             WHERE expires_at < datetime('now', '-2 days')
                OR used_at IS NOT NULL"
        );
    }

    public function countRecentPasswordResetRequests(
        string $emailHash,
        string $ipHash
    ): array {
        $stmt = $this->pdo->prepare(
            "SELECT
                SUM(CASE WHEN email_hash = ? THEN 1 ELSE 0 END) AS email_count,
                SUM(CASE WHEN ip_hash = ? THEN 1 ELSE 0 END) AS ip_count
             FROM password_reset_requests
             WHERE requested_at >= datetime('now', '-15 minutes')"
        );

        $stmt->execute([$emailHash, $ipHash]);
        $counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'email' => (int) ($counts['email_count'] ?? 0),
            'ip' => (int) ($counts['ip_count'] ?? 0),
        ];
    }

    public function recordPasswordResetRequest(
        string $emailHash,
        string $ipHash
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO password_reset_requests (email_hash, ip_hash)
             VALUES (?, ?)'
        );

        $stmt->execute([$emailHash, $ipHash]);
    }

    public function createPasswordReset(
        int $userId,
        string $tokenHash,
        string $expiresAt
    ): void {
        $this->pdo->beginTransaction();

        try {
            // Invalide tout ancien lien encore inutilisé de ce compte.
            $stmt = $this->pdo->prepare(
                'UPDATE password_resets
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?
                   AND used_at IS NULL'
            );
            $stmt->execute([$userId]);

            $stmt = $this->pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at)
                 VALUES (?, ?, ?)'
            );
            $stmt->execute([$userId, $tokenHash, $expiresAt]);

            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }

    public function hasValidPasswordReset(string $tokenHash): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1
             FROM password_resets
             WHERE token_hash = ?
               AND used_at IS NULL
               AND expires_at > CURRENT_TIMESTAMP
             LIMIT 1"
        );

        $stmt->execute([$tokenHash]);

        return (bool) $stmt->fetchColumn();
    }

    public function consumePasswordReset(
        string $tokenHash,
        string $passwordHash
    ): bool {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare(
                "SELECT user_id
                 FROM password_resets
                 WHERE token_hash = ?
                   AND used_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP
                 LIMIT 1"
            );
            $stmt->execute([$tokenHash]);
            $userId = $stmt->fetchColumn();

            if ($userId === false) {
                $this->pdo->rollBack();
                return false;
            }

            // La condition empêche de réutiliser le jeton.
            $stmt = $this->pdo->prepare(
                "UPDATE password_resets
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE token_hash = ?
                   AND used_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP"
            );
            $stmt->execute([$tokenHash]);

            if ($stmt->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $stmt = $this->pdo->prepare(
                'UPDATE users
                 SET password_hash = ?
                 WHERE id = ?
                   AND is_active = 1'
            );
            $stmt->execute([$passwordHash, (int) $userId]);

            if ($stmt->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            // Invalide les autres liens éventuels du même compte.
            $stmt = $this->pdo->prepare(
                'UPDATE password_resets
                 SET used_at = CURRENT_TIMESTAMP
                 WHERE user_id = ?
                   AND used_at IS NULL'
            );
            $stmt->execute([(int) $userId]);

            $this->pdo->commit();

            return true;
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $error;
        }
    }
}