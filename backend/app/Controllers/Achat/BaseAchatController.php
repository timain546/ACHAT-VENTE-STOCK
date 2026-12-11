<?php

namespace App\Controllers\Achat;

use App\Controllers\BaseController;
use DomainException;
use Throwable;

abstract class BaseAchatController extends BaseController
{
    protected function render(string $view, array $data = [], string $title = 'Module Achat'): string
    {
        $data['title']   = $title;
        $data['content'] = view($view, $data);

        return view('layout', $data);
    }

    protected function userId(): int
    {
        return (int) session()->get('user_id');
    }

    protected function success(string $message, string $route)
    {
        return redirect()->to(achat_url($route))->with('success', $message);
    }

    protected function error(string $message, string $route, bool $withInput = true)
    {
        $redirect = redirect()->to(achat_url($route))->with('error', $message);

        return $withInput ? $redirect->withInput() : $redirect;
    }

    /**
     * Exécute une action métier et convertit les erreurs métier en message flash.
     *
     * @return array{0: bool, 1: mixed}
     */
    protected function attempt(callable $callback): array
    {
        try {
            return [true, $callback()];
        } catch (DomainException $e) {
            return [false, $e->getMessage()];
        } catch (Throwable $e) {
            log_message('error', $e->getMessage() . "\n" . $e->getTraceAsString());

            return [false, 'Erreur technique : ' . $e->getMessage()];
        }
    }
}
