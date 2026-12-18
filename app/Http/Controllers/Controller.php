<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function isBfaOnlyUser($user): bool
    {
        if (!$user || $user->is_super_admin || !$user->can('view transsion bfa')) {
            return false;
        }

        if ($user->can('view dashboard') || $user->can('view clients') || $user->can('view payroll')) {
            return false;
        }

        if ($user->clients()->exists()) {
            $hasNonBfaClient = $user->clients()->where('is_active', 1)->get()->contains(function ($client) {
                $labels = collect([$client->client_name, $client->short_name, $client->client_dbname, $client->slug])->filter();
                return !$labels->contains(function ($label) {
                    $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $label));
                    return str_contains($norm, 'transsionbfa') || str_contains($norm, 'transburkina') || $norm === 'tbfa';
                });
            });
            if ($hasNonBfaClient) {
                return false;
            }
        }

        return true;
    }
}
