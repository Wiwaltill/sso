<?php
declare(strict_types=1);

namespace ProductionPortal;

use InvalidArgumentException;
use PDO;

function initializeProfiles(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS portal_profiles (
        user_id INTEGER PRIMARY KEY, first_name TEXT NOT NULL, last_name TEXT NOT NULL,
        avatar BLOB, avatar_type TEXT
    )");
}

function profileFields(PDO $db, int $id): array
{
    $stmt = $db->prepare('SELECT first_name, last_name, avatar_type FROM portal_profiles WHERE user_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function saveProfile(PDO $db, int $id, array $input, array $upload = []): void
{
    [$avatar, $type] = uploadedImage($upload, 'Profilbild');
    $replace = $avatar !== null;
    $stmt = $db->prepare('INSERT INTO portal_profiles (user_id, first_name, last_name, avatar, avatar_type)
        VALUES (?, ?, ?, ?, ?) ON CONFLICT(user_id) DO UPDATE SET
        first_name = excluded.first_name, last_name = excluded.last_name,
        avatar = CASE WHEN ? THEN excluded.avatar ELSE portal_profiles.avatar END,
        avatar_type = CASE WHEN ? THEN excluded.avatar_type ELSE portal_profiles.avatar_type END');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->bindValue(2, settingsText($input, 'first_name', 120));
    $stmt->bindValue(3, settingsText($input, 'last_name', 120));
    $stmt->bindValue(4, $avatar, $avatar === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
    $stmt->bindValue(5, $type);
    $stmt->bindValue(6, $replace, PDO::PARAM_BOOL);
    $stmt->bindValue(7, $replace, PDO::PARAM_BOOL);
    $stmt->execute();
}

function changeProfilePassword(PDO $db, array $user, array $input): string
{
    $current = $input['current_password'] ?? null;
    if (!is_string($current) || strlen($current) > 72 || str_contains($current, "\0")
        || !password_verify($current, $user['password'])) {
        throw new InvalidArgumentException('Das aktuelle Passwort ist falsch.');
    }
    $password = $input['new_password'] ?? null;
    if (!is_string($password) || $password !== ($input['new_password_repeat'] ?? null)) {
        throw new InvalidArgumentException('Die neuen Passwörter stimmen nicht überein.');
    }
    $hash = passwordHash($password);
    $stmt = $db->prepare('UPDATE users SET password = ? WHERE id = ? AND password = ? AND active = 1');
    $stmt->execute([$hash, $user['id'], $user['password']]);
    if ($stmt->rowCount() !== 1) {
        throw new InvalidArgumentException('Dein Konto wurde geändert. Bitte melde dich erneut an.');
    }
    return $hash;
}
