<?php

namespace App\Services\Achat;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use DomainException;
use Throwable;

/**
 * Base commune : transaction, verrouillage, numérotation, audit, paramètres.
 */
abstract class BaseAchatService
{
    protected BaseConnection $db;
    protected AuditService $audit;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? Database::connect();
        $this->audit = new AuditService($this->db);
    }

    protected function runInTransaction(callable $callback)
    {
        $this->db->transBegin();

        try {
            $result = $callback();
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    protected function nextNumber(string $docType, int $year): string
    {
        $row = $this->db->query(
            'SELECT next_document_number(?, ?) AS reference',
            [$docType, $year]
        )->getRowArray();

        if (! $row || empty($row['reference'])) {
            throw new DomainException('Impossible de générer la numérotation du document.');
        }

        return $row['reference'];
    }

    protected function lockRow(string $table, int $id): array
    {
        $allowed = [
            'purchase_request', 'purchase_order', 'receipt', 'supplier_return',
            'supplier_invoice', 'supplier_credit_note', 'payment',
        ];
        if (! in_array($table, $allowed, true)) {
            throw new DomainException('Table non verrouillable : ' . $table);
        }

        $row = $this->db->query(
            'SELECT * FROM ' . $table . ' WHERE id = ? FOR UPDATE',
            [$id]
        )->getRowArray();

        if (! $row) {
            throw new DomainException('Document introuvable.');
        }

        return $row;
    }

    protected function setting(string $key, string $default = ''): string
    {
        $row = $this->db->table('app_setting')->where('setting_key', $key)->get()->getRowArray();

        return $row ? (string) $row['setting_value'] : $default;
    }

    protected function settingBool(string $key, bool $default = false): bool
    {
        $value = strtolower($this->setting($key, $default ? 'true' : 'false'));

        return in_array($value, ['1', 'true', 'oui', 'yes', 'on'], true);
    }

    protected function settingInt(string $key, int $default = 0): int
    {
        return (int) $this->setting($key, (string) $default);
    }

    protected function settingDecimal(string $key, string $default = '0'): string
    {
        return $this->setting($key, $default);
    }

    protected function now(): string
    {
        return date('Y-m-d H:i:sP');
    }

    protected function today(): string
    {
        return date('Y-m-d');
    }

    protected function currentUserId(): ?int
    {
        $id = session()->get('user_id');

        return $id ? (int) $id : null;
    }

    protected function affectedRows(): int
    {
        return $this->db->affectedRows();
    }

    protected function numeric($value): string
    {
        return \App\Libraries\Decimal::str(
            \App\Libraries\Decimal::scaled($value, \App\Libraries\Decimal::AMOUNT_SCALE),
            \App\Libraries\Decimal::AMOUNT_SCALE
        );
    }

    protected function numericQty($value): string
    {
        return \App\Libraries\Decimal::str(
            \App\Libraries\Decimal::scaled($value, \App\Libraries\Decimal::QTY_SCALE),
            \App\Libraries\Decimal::QTY_SCALE
        );
    }

    protected function assertNotEmpty($value, string $message): void
    {
        if ($value === null || trim((string) $value) === '') {
            throw new DomainException($message);
        }
    }

    protected function assertPositive($value, string $message, int $scale = \App\Libraries\Decimal::AMOUNT_SCALE): void
    {
        if (\App\Libraries\Decimal::compare($value, '0', $scale) <= 0) {
            throw new DomainException($message);
        }
    }

    protected function assertNotNegative($value, string $message, int $scale = \App\Libraries\Decimal::AMOUNT_SCALE): void
    {
        if (\App\Libraries\Decimal::compare($value, '0', $scale) < 0) {
            throw new DomainException($message);
        }
    }

    protected function getRoles(): array
    {
        return session()->get('roles') ?? [];
    }

    protected function isAdmin(): bool
    {
        return in_array('ADMIN', $this->getRoles(), true);
    }

    /**
     * Charge un utilisateur avec ses rôles.
     */
    public function userWithRoles(int $userId): ?array
    {
        $user = $this->db->table('app_user')->where('id', $userId)->get()->getRowArray();
        if (! $user) {
            return null;
        }

        $user['roles'] = array_column(
            $this->db->table('user_role ur')
                ->select('r.code')
                ->join('role r', 'r.id = ur.role_id')
                ->where('ur.user_id', $userId)
                ->get()
                ->getResultArray(),
            'code'
        );

        return $user;
    }
}
