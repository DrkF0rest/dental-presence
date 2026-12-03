<?php

/**
 * Helper class untuk generate dan manage username_id
 * Format: G000 (Guru), A000 (Admin), S000 (Staff)
 */
class UsernameIdHelper
{
    private static $prefixes = [
        'Guru' => 'G',
        'Admin' => 'A',
        'Staff' => 'S'
    ];

    /**
     * Generate username_id untuk user baru
     * 
     * @param PDO $pdo Database connection
     * @param string $role Role user (Guru, Admin, Staff)
     * @return string Username ID dalam format G001, A001, dst
     */
    public static function generate($pdo, $role)
    {
        // Validasi role
        if (!isset(self::$prefixes[$role])) {
            throw new Exception("Role tidak valid: $role");
        }

        $prefix = self::$prefixes[$role];

        try {
            // Dapatkan nomor terakhir untuk role ini
            $prefixLength = strlen($prefix) + 1;
            $stmt = $pdo->prepare(
                "SELECT CAST(SUBSTRING(username_id, ?) AS UNSIGNED) as number
                FROM user
                WHERE role = ? AND username_id IS NOT NULL
                ORDER BY CAST(SUBSTRING(username_id, ?) AS UNSIGNED) DESC
                LIMIT 1"
            );
            $stmt->execute([$prefixLength, $role, $prefixLength]);
            $result = $stmt->fetch();

            $nextNumber = 1;
            if ($result && isset($result['number'])) {
                $nextNumber = (int)$result['number'] + 1;
            }

            $usernameId = $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

            return $usernameId;
        } catch (Exception $e) {
            throw new Exception("Error generating username_id: " . $e->getMessage());
        }
    }

    /**
     * Get prefix berdasarkan role
     * 
     * @param string $role Role user
     * @return string Prefix (G, A, S)
     */
    public static function getPrefix($role)
    {
        return self::$prefixes[$role] ?? null;
    }

    /**
     * Validate format username_id
     * 
     * @param string $usernameId ID yang akan divalidasi
     * @return bool True jika format valid
     */
    public static function validate($usernameId)
    {
        $pattern = '/^(G|A|S)\d{3,}$/';
        return preg_match($pattern, $usernameId) === 1;
    }

    /**
     * Extract role dari username_id
     * 
     * @param string $usernameId
     * @return string|null Role yang sesuai atau null jika tidak valid
     */
    public static function extractRole($usernameId)
    {
        $prefix = preg_replace('/\d+$/', '', $usernameId);
        $roleMap = array_flip(self::$prefixes);
        return $roleMap[$prefix] ?? null;
    }

}
