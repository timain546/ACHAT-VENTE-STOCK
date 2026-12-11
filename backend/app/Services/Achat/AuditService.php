<?php

namespace App\Services\Achat;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Journal d'audit en ajout seul. Chaque action sensible y est consignée.
 */
class AuditService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function log(
        string $action,
        string $entityType,
        $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null
    ): void {
        if ($userId === null) {
            $userId = session()->get('user_id') ? (int) session()->get('user_id') : null;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $ip = null;
        }

        $this->db->table('audit_log')->insert([
            'user_id'     => $userId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId === null ? null : (string) $entityId,
            'old_values'  => $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE),
            'new_values'  => $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
            'ip'          => $ip,
        ]);
    }

    public function list(array $filters = [], int $limit = 200): array
    {
        $builder = $this->db->table('audit_log a')
            ->select('a.*, u.username, u.full_name')
            ->join('app_user u', 'u.id = a.user_id', 'left')
            ->orderBy('a.created_at', 'DESC')
            ->orderBy('a.id', 'DESC')
            ->limit($limit);

        if (! empty($filters['entity_type'])) {
            $builder->where('a.entity_type', $filters['entity_type']);
        }
        if (! empty($filters['entity_id'])) {
            $builder->where('a.entity_id', (string) $filters['entity_id']);
        }
        if (! empty($filters['user_id'])) {
            $builder->where('a.user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['action'])) {
            $builder->like('a.action', $filters['action']);
        }

        return $builder->get()->getResultArray();
    }

    public function forEntity(string $entityType, $entityId): array
    {
        return $this->db->table('audit_log a')
            ->select('a.*, u.username, u.full_name')
            ->join('app_user u', 'u.id = a.user_id', 'left')
            ->where('a.entity_type', $entityType)
            ->where('a.entity_id', (string) $entityId)
            ->orderBy('a.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }
}
