<?php

namespace App\Policies;

use App\Domain\Billing\Billing;
use App\Models\Server;
use App\Models\User;

/**
 * Własność maszyny jest granicą, której nie przekracza nikt poza personelem.
 * Sprawdzenie idzie przez politykę, a nie przez warunek w kontrolerze, żeby
 * nowy endpoint nie mógł jej przypadkiem pominąć.
 *
 * Na własnej maszynie decydują uprawnienia użytkownika (servers.*). Personel
 * na cudzej maszynie potrzebuje admin.servers, a operacji niszczących dane
 * (reinstalacja, usunięcie, przywrócenie kopii) może dokonać tylko administrator.
 */
class ServerPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isSuspended();
    }

    public function view(User $user, Server $server): bool
    {
        return ! $user->isSuspended()
            && ($server->user_id === $user->id || $this->staffAccess($user) || $server->shareFor($user) !== null);
    }

    /** Udostępnianie maszyny innym — tylko właściciel (i personel). */
    public function share(User $user, Server $server): bool
    {
        return ! $user->isSuspended() && ($server->user_id === $user->id || $this->staffAccess($user));
    }

    /** Zmiana właściciela — administrator. */
    public function transfer(User $user, Server $server): bool
    {
        return ! $user->isSuspended() && $user->isAdmin();
    }

    /** Operacje bez osobnego uprawnienia: podgląd hasła, statystyki na żywo. */
    public function operate(User $user, Server $server): bool
    {
        return $this->view($user, $server);
    }

    public function power(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.power');
    }

    public function console(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.console');
    }

    public function firewall(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.firewall');
    }

    public function snapshots(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.snapshots');
    }

    public function resize(User $user, Server $server): bool
    {
        // Z włączonym billingiem większy pakiet to płatna zmiana — klient nie przechodzi na niego sam.
        if (Billing::enabled() && ! $user->isStaff()) {
            return false;
        }

        return $this->allowed($user, $server, 'servers.resize');
    }

    public function rebuild(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.rebuild', destructive: true);
    }

    public function resetPassword(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.password');
    }

    public function iso(User $user, Server $server): bool
    {
        return ! $server->isContainer() && $this->allowed($user, $server, 'servers.iso');
    }

    /** Przywrócenie kopii nadpisuje dysk — jak reinstalacja. */
    public function restoreSnapshot(User $user, Server $server): bool
    {
        return $this->allowed($user, $server, 'servers.snapshots', destructive: true);
    }

    /**
     * Usunięcie maszyny razem z dyskiem — tylko personel. Klient nie kasuje
     * maszyny wprost: usługę ze sklepu anuluje w billingu (z wybranym
     * terminem), a maszynę z zewnętrznego billingu (WHMCS, Blesta,
     * Paymenter) usuwa tamten system przez API. Wyjątek: maszyny z pakietu
     * zasobów, któremu administrator pozwolił na usuwanie przez klienta.
     */
    public function destroy(User $user, Server $server): bool
    {
        if ($this->staffAccess($user)) {
            return $this->allowed($user, $server, 'servers.delete', destructive: true);
        }

        return $server->resource_pack_id !== null && $server->user_id === $user->id
            && (bool) $server->resourcePack?->customer_can_delete
            && $this->allowed($user, $server, 'servers.delete', destructive: true);
    }

    /** Limit i licznik transferu maszyny — personel obsługujący maszyny. */
    public function manageTraffic(User $user, Server $server): bool
    {
        return $this->staffAccess($user) && ! $user->isSuspended();
    }

    /** Usunięcie tylko z panelu (bez węzła) — wyłącznie administrator. */
    /** Personel: twardy limit procesora maszyny. */
    public function manageResources(User $user, Server $server): bool
    {
        return $this->staffAccess($user) && ! $user->isSuspended();
    }

    public function purge(User $user, Server $server): bool
    {
        return ! $user->isSuspended() && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        // Z włączonym billingiem klient zamawia przez sklep (płatność przed utworzeniem).
        if (Billing::enabled() && ! $user->isStaff()) {
            return false;
        }

        return $user->hasPermission('servers.order');
    }

    private function allowed(User $user, Server $server, string $permission, bool $destructive = false): bool
    {
        if ($user->isSuspended()) {
            return false;
        }

        if ($server->user_id === $user->id) {
            return $user->hasPermission($permission);
        }
        // Udostępniona maszyna: tylko nadane uprawnienia; usunięcia nie da się nadać.
        if (($share = $server->shareFor($user)) !== null && ! $this->staffAccess($user)) {
            return $share->allows($permission);
        }

        // Support celowo nie może usunąć ani przebudować cudzej maszyny —
        // to nieodwracalna utrata danych klienta.
        return $this->staffAccess($user) && (! $destructive || $user->isAdmin());
    }

    private function staffAccess(User $user): bool
    {
        return $user->isStaff() && $user->hasPermission('admin.servers');
    }
}
