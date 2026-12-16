<?php

namespace App\Services\ExternalUsers;

use App\Models\ContractorContact;
use App\Models\ExternalUserInvite;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExternalUserInviteService
{
    public const ALREADY_ACTIVATED_STATUS = 'Аккаунт уже создан — войдите';

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function generateToken(): string
    {
        return Str::lower(Str::random(48));
    }

    /**
     * @return array{invite: ExternalUserInvite, token: string, url: string}
     */
    public function createInvite(
        ContractorContact $contact,
        string $externalParty,
        User $createdBy,
        ?User $linkedUser = null,
    ): array {
        $token = $this->generateToken();
        $tokenHash = $this->hashToken($token);
        $expiresAt = now()->addDays(max(1, (int) config('external_users.invite_ttl_days', 14)));

        $invite = DB::transaction(function () use ($contact, $externalParty, $createdBy, $linkedUser, $tokenHash, $expiresAt): ExternalUserInvite {
            // Revoke only still-open invites; consumed cabinets keep their history.
            ExternalUserInvite::query()
                ->where('contractor_contact_id', $contact->id)
                ->whereNull('consumed_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return ExternalUserInvite::query()->create([
                'contractor_contact_id' => $contact->id,
                'contractor_id' => $contact->contractor_id,
                'external_party' => $externalParty,
                'token_hash' => $tokenHash,
                'created_by' => $createdBy->id,
                'user_id' => $linkedUser?->id,
                'expires_at' => $expiresAt,
            ]);
        });

        return [
            'invite' => $invite,
            'token' => $token,
            'url' => route('external.invite.show', ['token' => $token]),
        ];
    }

    public function resolveByToken(string $token): ?ExternalUserInvite
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        return ExternalUserInvite::query()
            ->with(['contact', 'contractor', 'user'])
            ->where('token_hash', $this->hashToken($token))
            ->first();
    }

    public function redirectToExistingAccountLogin(): RedirectResponse
    {
        return redirect()
            ->route('mobile.login')
            ->with('status', self::ALREADY_ACTIVATED_STATUS);
    }

    /**
     * Single-use consume under row lock — concurrent POSTs cannot both activate.
     *
     * Consumed invites (even past expires_at) redirect to login instead of 410.
     * TTL / revoke still fail closed for unactivated invites.
     *
     * @param  callable(User): void  $activateUser
     */
    public function consumeOpenInvite(string $token, callable $activateUser): User
    {
        return DB::transaction(function () use ($token, $activateUser): User {
            $invite = ExternalUserInvite::query()
                ->with(['user'])
                ->where('token_hash', $this->hashToken(trim($token)))
                ->lockForUpdate()
                ->first();

            if ($invite === null || $invite->isRevoked()) {
                abort(410, 'Ссылка недействительна или истекла.');
            }

            if ($invite->isConsumed()) {
                throw new HttpResponseException($this->redirectToExistingAccountLogin());
            }

            if ($invite->isExpired()) {
                abort(410, 'Ссылка недействительна или истекла.');
            }

            $user = $invite->user;

            if (! $user instanceof User) {
                abort(410, 'Пользователь не найден.');
            }

            // Idempotent: external user already activated — login path, no second account.
            if (filled($user->getRawOriginal('password'))) {
                $invite->forceFill(['consumed_at' => now()])->save();

                throw new HttpResponseException($this->redirectToExistingAccountLogin());
            }

            $activateUser($user);

            $invite->forceFill(['consumed_at' => now()])->save();

            return $user->fresh() ?? $user;
        });
    }
}
