<?php

namespace App\Controllers\Achat;

use App\Controllers\BaseController;
use App\Services\Achat\AuditService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class Auth extends BaseController
{
    public function login()
    {
        if (session()->get('user_id')) {
            return redirect()->to(site_url('achats'));
        }

        return view('auth/login', ['title' => 'Connexion']);
    }

    public function attempt()
    {
        $rules = [
            'username' => 'required|min_length[2]|max_length[60]',
            'password' => 'required|min_length[4]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->to(site_url('login'))->with('error', 'Identifiants invalides.')->withInput();
        }

        $db       = Database::connect();
        $username = trim((string) $this->request->getPost('username'));
        $user     = $db->table('app_user')->where('username', $username)->where('is_active', true)->get()->getRowArray();

        if (! $user || ! password_verify((string) $this->request->getPost('password'), $user['password_hash'])) {
            $db->table('audit_log')->insert([
                'user_id'     => null,
                'action'      => 'ECHEC_CONNEXION',
                'entity_type' => 'app_user',
                'entity_id'   => $username,
                'new_values'  => json_encode(['username' => $username], JSON_UNESCAPED_UNICODE),
                'ip'          => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            return redirect()->to(site_url('login'))->with('error', 'Nom d\'utilisateur ou mot de passe incorrect.')->withInput();
        }

        $roles = array_column(
            $db->table('user_role ur')
                ->select('r.code')
                ->join('role r', 'r.id = ur.role_id')
                ->where('ur.user_id', (int) $user['id'])
                ->get()
                ->getResultArray(),
            'code'
        );

        session()->regenerate(true);
        session()->set([
            'user_id'   => (int) $user['id'],
            'username'  => $user['username'],
            'full_name' => $user['full_name'],
            'roles'     => $roles,
        ]);

        (new AuditService($db))->log('CONNEXION', 'app_user', (int) $user['id'], null, [
            'username' => $user['username'],
        ], (int) $user['id']);

        return redirect()->to(site_url('achats'))->with('success', 'Bienvenue, ' . $user['full_name'] . '.');
    }

    public function logout(): ResponseInterface
    {
        if (session()->get('user_id')) {
            (new AuditService())->log('DECONNEXION', 'app_user', (int) session()->get('user_id'), null, null, (int) session()->get('user_id'));
        }

        session()->destroy();

        return redirect()->to(site_url('login'));
    }
}
