<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Contrôle de rôle côté serveur.
 * Exemple de route : ['filter' => 'role:ADMIN,FINANCE'].
 * ADMIN est toujours autorisé (consultation/supervision).
 */
class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $userRoles = session()->get('roles') ?? [];

        if (in_array('ADMIN', $userRoles, true)) {
            return null;
        }

        $allowed = [];
        foreach ((array) ($arguments ?? []) as $arg) {
            foreach (explode(',', (string) $arg) as $role) {
                $role = trim($role);
                if ($role !== '') {
                    $allowed[] = $role;
                }
            }
        }

        if ($allowed === [] || array_intersect($allowed, $userRoles) !== []) {
            return null;
        }

        $response = service('response');
        $response->setStatusCode(ResponseInterface::HTTP_FORBIDDEN);

        return $response->setBody(view('errors/html/error_403', [
            'message' => "Vous n'avez pas le rôle requis pour cette action.",
        ]));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
