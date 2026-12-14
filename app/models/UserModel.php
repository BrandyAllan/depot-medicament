<?php

class UserModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getAll(string $sort = 'name', string $dir = 'ASC'): array
    {
        $columns = [
            'name' => 'full_name COLLATE NOCASE',
            'email' => 'email COLLATE NOCASE',
            'role' => 'role COLLATE NOCASE',
            'status' => 'is_active',
            'created_at' => 'created_at',
        ];

        $orderBy = $columns[$sort] ?? $columns['name'];
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';

        $stmt = $this->pdo->query(
            "SELECT id, full_name, email, role, is_active, email_verified_at, pending_email, created_at
            FROM users
            ORDER BY $orderBy $direction"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(
        string $name,
        string $email,
        string $passwordHash,
        string $role
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $passwordHash, $role]);
        return (int) $this->pdo->lastInsertId();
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

    public function getPasswordHash(int $userId): string|false
    {
        $stmt = $this->pdo->prepare(
            'SELECT password_hash FROM users WHERE id = ?'
        );
        $stmt->execute([$userId]);

        $hash = $stmt->fetchColumn();

        return $hash === false ? false : (string) $hash;
    }

    public function updateProfile(
        int $userId,
        string $name,
        string $email,
        ?string $passwordHash = null
    ): void {
        if ($passwordHash !== null) {
            $stmt = $this->pdo->prepare(
                'UPDATE users
                SET full_name = ?, email = ?, password_hash = ?
                WHERE id = ?'
            );
            $stmt->execute([$name, $email, $passwordHash, $userId]);

            return;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users
            SET full_name = ?, email = ?
            WHERE id = ?'
        );
        $stmt->execute([$name, $email, $userId]);
    }

    public function setPendingEmail(int $userId, string $email): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users SET pending_email = ? WHERE id = ?'
        );
        $stmt->execute([$email, $userId]);
    }
}