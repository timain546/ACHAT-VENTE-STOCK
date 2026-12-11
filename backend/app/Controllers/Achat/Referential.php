<?php

namespace App\Controllers\Achat;

use App\Libraries\Decimal;
use App\Services\Achat\AuditService;
use Config\Database;

class Referential extends BaseAchatController
{
    public function index()
    {
        $db = Database::connect();

        $users = $db->table('app_user u')
            ->select('u.*, string_agg(r.code, \', \' ORDER BY r.code) AS role_codes')
            ->join('user_role ur', 'ur.user_id = u.id', 'left')
            ->join('role r', 'r.id = ur.role_id', 'left')
            ->groupBy('u.id')
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        $data = [
            'users'       => $users,
            'roles'       => $db->table('role')->orderBy('code')->get()->getResultArray(),
            'suppliers'   => $db->table('supplier')->orderBy('name')->get()->getResultArray(),
            'products'    => $db->table('product p')->select('p.*, tr.label AS tax_label')->join('tax_rate tr', 'tr.id = p.default_tax_rate_id', 'left')->orderBy('p.label')->get()->getResultArray(),
            'taxRates'    => $db->table('tax_rate')->orderBy('rate', 'DESC')->get()->getResultArray(),
            'costCenters' => $db->table('cost_center')->orderBy('code')->get()->getResultArray(),
            'budgets'     => $db->table('budget b')->select('b.*, cc.code AS cost_center_code, cc.label AS cost_center_label')->join('cost_center cc', 'cc.id = b.cost_center_id')->orderBy('b.fiscal_year', 'DESC')->orderBy('cc.code')->get()->getResultArray(),
            'levels'      => $db->table('approval_level')->orderBy('level')->get()->getResultArray(),
            'settings'    => $db->table('app_setting')->orderBy('setting_key')->get()->getResultArray(),
        ];

        return $this->render('referentials/index', $data, 'Référentiels et paramètres');
    }

    public function saveSetting()
    {
        $db    = Database::connect();
        $key   = (string) $this->request->getPost('setting_key');
        $value = trim((string) $this->request->getPost('setting_value'));

        $existing = $db->table('app_setting')->where('setting_key', $key)->get()->getRowArray();
        if (! $existing) {
            return $this->error('Paramètre inconnu.', 'admin/referentiels');
        }

        $db->table('app_setting')->where('setting_key', $key)->update(['setting_value' => $value]);
        (new AuditService($db))->log('MODIFICATION_PARAMETRE', 'app_setting', $key, ['value' => $existing['setting_value']], ['value' => $value], $this->userId());

        return $this->success('Paramètre « ' . $key . ' » mis à jour.', 'admin/referentiels');
    }

    public function storeUser()
    {
        $db = Database::connect();

        [$ok, $result] = $this->attempt(function () use ($db) {
            $username = trim((string) $this->request->getPost('username'));
            $password = (string) $this->request->getPost('password');
            $fullName = trim((string) $this->request->getPost('full_name'));
            if ($username === '' || $fullName === '' || strlen($password) < 6) {
                throw new \DomainException('Nom d\'utilisateur, nom complet et mot de passe (6 caractères minimum) sont obligatoires.');
            }
            if ($db->table('app_user')->where('username', $username)->countAllResults() > 0) {
                throw new \DomainException('Ce nom d\'utilisateur existe déjà.');
            }

            $db->table('app_user')->insert([
                'username'      => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name'     => $fullName,
                'email'         => trim((string) $this->request->getPost('email')) ?: null,
                'is_active'     => true,
            ]);
            $id = (int) $db->insertID();

            $this->syncRoles($db, $id, (array) $this->request->getPost('roles'));
            (new AuditService($db))->log('CREATION_UTILISATEUR', 'app_user', $id, null, ['username' => $username, 'roles' => $this->request->getPost('roles')], $this->userId());

            return $id;
        });

        return $ok
            ? $this->success('Utilisateur créé.', 'admin/referentiels')
            : $this->error((string) $result, 'admin/referentiels');
    }

    public function updateUser(int $id)
    {
        $db   = Database::connect();
        $user = $db->table('app_user')->where('id', $id)->get()->getRowArray();
        if (! $user) {
            return $this->error('Utilisateur introuvable.', 'admin/referentiels');
        }

        [$ok, $result] = $this->attempt(function () use ($db, $id, $user) {
            $fullName = trim((string) $this->request->getPost('full_name'));
            if ($fullName === '') {
                throw new \DomainException('Le nom complet est obligatoire.');
            }

            $update = [
                'full_name' => $fullName,
                'email'     => trim((string) $this->request->getPost('email')) ?: null,
                'is_active' => (bool) $this->request->getPost('is_active'),
            ];
            $password = (string) $this->request->getPost('password');
            if ($password !== '') {
                if (strlen($password) < 6) {
                    throw new \DomainException('Le nouveau mot de passe doit contenir au moins 6 caractères.');
                }
                $update['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }

            $db->table('app_user')->where('id', $id)->update($update);
            $this->syncRoles($db, $id, (array) $this->request->getPost('roles'));
            (new AuditService($db))->log('MODIFICATION_UTILISATEUR', 'app_user', $id, ['full_name' => $user['full_name'], 'is_active' => $user['is_active']], $update, $this->userId());

            return true;
        });

        return $ok
            ? $this->success('Utilisateur mis à jour.', 'admin/referentiels')
            : $this->error((string) $result, 'admin/referentiels');
    }

    public function storeSupplier()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $code = trim((string) $this->request->getPost('code'));
            $name = trim((string) $this->request->getPost('name'));
            if ($code === '' || $name === '') {
                throw new \DomainException('Code et nom du fournisseur sont obligatoires.');
            }
            if ($db->table('supplier')->where('code', $code)->countAllResults() > 0) {
                throw new \DomainException('Ce code fournisseur existe déjà.');
            }
            $db->table('supplier')->insert([
                'code'       => $code,
                'name'       => $name,
                'tax_number' => trim((string) $this->request->getPost('tax_number')) ?: null,
                'email'      => trim((string) $this->request->getPost('email')) ?: null,
                'phone'      => trim((string) $this->request->getPost('phone')) ?: null,
                'address'    => trim((string) $this->request->getPost('address')) ?: null,
                'is_active'  => true,
            ]);
            $id = (int) $db->insertID();
            (new AuditService($db))->log('CREATION_FOURNISSEUR', 'supplier', $id, null, ['code' => $code, 'name' => $name], $this->userId());

            return $id;
        });

        return $ok ? $this->success('Fournisseur créé.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function updateSupplier(int $id)
    {
        $db = Database::connect();
        $supplier = $db->table('supplier')->where('id', $id)->get()->getRowArray();
        if (! $supplier) {
            return $this->error('Fournisseur introuvable.', 'admin/referentiels');
        }

        [$ok, $result] = $this->attempt(function () use ($db, $id, $supplier) {
            $name = trim((string) $this->request->getPost('name'));
            if ($name === '') {
                throw new \DomainException('Le nom du fournisseur est obligatoire.');
            }
            $update = [
                'name'       => $name,
                'tax_number' => trim((string) $this->request->getPost('tax_number')) ?: null,
                'email'      => trim((string) $this->request->getPost('email')) ?: null,
                'phone'      => trim((string) $this->request->getPost('phone')) ?: null,
                'address'    => trim((string) $this->request->getPost('address')) ?: null,
                'is_active'  => (bool) $this->request->getPost('is_active'),
            ];
            $db->table('supplier')->where('id', $id)->update($update);
            (new AuditService($db))->log('MODIFICATION_FOURNISSEUR', 'supplier', $id, $supplier, $update, $this->userId());

            return true;
        });

        return $ok ? $this->success('Fournisseur mis à jour.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function storeProduct()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $code  = trim((string) $this->request->getPost('code'));
            $label = trim((string) $this->request->getPost('label'));
            if ($code === '' || $label === '') {
                throw new \DomainException('Code et libellé de l\'article sont obligatoires.');
            }
            if ($db->table('product')->where('code', $code)->countAllResults() > 0) {
                throw new \DomainException('Ce code article existe déjà.');
            }
            $db->table('product')->insert([
                'code'                => $code,
                'label'               => $label,
                'unit'                => trim((string) $this->request->getPost('unit')) ?: 'unité',
                'default_tax_rate_id' => $this->request->getPost('default_tax_rate_id') ? (int) $this->request->getPost('default_tax_rate_id') : null,
                'is_active'           => true,
            ]);
            $id = (int) $db->insertID();
            (new AuditService($db))->log('CREATION_ARTICLE', 'product', $id, null, ['code' => $code, 'label' => $label], $this->userId());

            return $id;
        });

        return $ok ? $this->success('Article créé.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function updateProduct(int $id)
    {
        $db = Database::connect();
        $product = $db->table('product')->where('id', $id)->get()->getRowArray();
        if (! $product) {
            return $this->error('Article introuvable.', 'admin/referentiels');
        }

        [$ok, $result] = $this->attempt(function () use ($db, $id, $product) {
            $label = trim((string) $this->request->getPost('label'));
            if ($label === '') {
                throw new \DomainException('Le libellé de l\'article est obligatoire.');
            }
            $update = [
                'label'               => $label,
                'unit'                => trim((string) $this->request->getPost('unit')) ?: 'unité',
                'default_tax_rate_id' => $this->request->getPost('default_tax_rate_id') ? (int) $this->request->getPost('default_tax_rate_id') : null,
                'is_active'           => (bool) $this->request->getPost('is_active'),
            ];
            $db->table('product')->where('id', $id)->update($update);
            (new AuditService($db))->log('MODIFICATION_ARTICLE', 'product', $id, $product, $update, $this->userId());

            return true;
        });

        return $ok ? $this->success('Article mis à jour.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function storeTaxRate()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $code = trim((string) $this->request->getPost('code'));
            $label = trim((string) $this->request->getPost('label'));
            $rate = $this->request->getPost('rate');
            if ($code === '' || $label === '') {
                throw new \DomainException('Code et libellé du taux sont obligatoires.');
            }
            if (Decimal::compare($rate, '0', 2) < 0 || Decimal::compare($rate, '100', 2) > 0) {
                throw new \DomainException('Le taux doit être compris entre 0 et 100.');
            }
            $db->table('tax_rate')->insert(['code' => $code, 'label' => $label, 'rate' => $rate, 'is_active' => true]);
            $id = (int) $db->insertID();
            (new AuditService($db))->log('CREATION_TAUX_TVA', 'tax_rate', $id, null, ['code' => $code, 'rate' => $rate], $this->userId());

            return $id;
        });

        return $ok ? $this->success('Taux de TVA créé.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function storeCostCenter()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $code = trim((string) $this->request->getPost('code'));
            $label = trim((string) $this->request->getPost('label'));
            if ($code === '' || $label === '') {
                throw new \DomainException('Code et libellé du centre de coût sont obligatoires.');
            }
            if ($db->table('cost_center')->where('code', $code)->countAllResults() > 0) {
                throw new \DomainException('Ce code centre de coût existe déjà.');
            }
            $db->table('cost_center')->insert(['code' => $code, 'label' => $label, 'is_active' => true]);
            $id = (int) $db->insertID();
            (new AuditService($db))->log('CREATION_CENTRE_COUT', 'cost_center', $id, null, ['code' => $code, 'label' => $label], $this->userId());

            return $id;
        });

        return $ok ? $this->success('Centre de coût créé.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function updateCostCenter(int $id)
    {
        $db = Database::connect();
        $center = $db->table('cost_center')->where('id', $id)->get()->getRowArray();
        if (! $center) {
            return $this->error('Centre de coût introuvable.', 'admin/referentiels');
        }

        [$ok, $result] = $this->attempt(function () use ($db, $id, $center) {
            $label = trim((string) $this->request->getPost('label'));
            if ($label === '') {
                throw new \DomainException('Le libellé est obligatoire.');
            }
            $update = ['label' => $label, 'is_active' => (bool) $this->request->getPost('is_active')];
            $db->table('cost_center')->where('id', $id)->update($update);
            (new AuditService($db))->log('MODIFICATION_CENTRE_COUT', 'cost_center', $id, $center, $update, $this->userId());

            return true;
        });

        return $ok ? $this->success('Centre de coût mis à jour.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function saveBudget()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $costCenterId = (int) $this->request->getPost('cost_center_id');
            $year         = (int) $this->request->getPost('fiscal_year');
            $amount       = $this->request->getPost('amount');
            if ($costCenterId <= 0 || $year < 2000) {
                throw new \DomainException('Centre de coût et exercice sont obligatoires.');
            }
            if (Decimal::compare($amount, '0', 2) < 0) {
                throw new \DomainException('Le budget ne peut pas être négatif.');
            }

            $existing = $db->table('budget')->where('cost_center_id', $costCenterId)->where('fiscal_year', $year)->get()->getRowArray();
            if ($existing) {
                $db->table('budget')->where('id', (int) $existing['id'])->update(['amount' => $amount]);
                (new AuditService($db))->log('MODIFICATION_BUDGET', 'budget', (int) $existing['id'], ['amount' => $existing['amount']], ['amount' => $amount], $this->userId());
            } else {
                $db->table('budget')->insert(['cost_center_id' => $costCenterId, 'fiscal_year' => $year, 'amount' => $amount]);
                $id = (int) $db->insertID();
                (new AuditService($db))->log('CREATION_BUDGET', 'budget', $id, null, ['cost_center_id' => $costCenterId, 'fiscal_year' => $year, 'amount' => $amount], $this->userId());
            }

            return true;
        });

        return $ok ? $this->success('Budget enregistré.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    public function saveApprovalLevel()
    {
        $db = Database::connect();
        [$ok, $result] = $this->attempt(function () use ($db) {
            $level = (int) $this->request->getPost('level');
            $label = trim((string) $this->request->getPost('label'));
            $max   = trim((string) $this->request->getPost('max_amount'));
            if ($level <= 0 || $label === '') {
                throw new \DomainException('Niveau et libellé sont obligatoires.');
            }

            $data = [
                'level'     => $level,
                'label'     => $label,
                'max_amount' => $max === '' ? null : $max,
                'is_active' => (bool) $this->request->getPost('is_active'),
            ];
            $existing = $db->table('approval_level')->where('level', $level)->get()->getRowArray();
            if ($existing) {
                $db->table('approval_level')->where('id', (int) $existing['id'])->update($data);
                (new AuditService($db))->log('MODIFICATION_SEUIL', 'approval_level', (int) $existing['id'], $existing, $data, $this->userId());
            } else {
                $db->table('approval_level')->insert($data);
                $id = (int) $db->insertID();
                (new AuditService($db))->log('CREATION_SEUIL', 'approval_level', $id, null, $data, $this->userId());
            }

            return true;
        });

        return $ok ? $this->success('Seuil d\'approbation enregistré.', 'admin/referentiels') : $this->error((string) $result, 'admin/referentiels');
    }

    protected function syncRoles($db, int $userId, array $roles): void
    {
        $db->table('user_role')->where('user_id', $userId)->delete();
        foreach (array_unique($roles) as $code) {
            $role = $db->table('role')->where('code', $roleCode = trim((string) $code))->get()->getRowArray();
            if ($role) {
                $db->table('user_role')->insert(['user_id' => $userId, 'role_id' => (int) $role['id']]);
            }
        }
    }
}
