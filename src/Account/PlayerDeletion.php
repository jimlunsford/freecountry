<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;

/**
 * Deletes a player and everything tied to them, in one transaction. bin/player uses it.
 *
 * Tied to a player, and deleted:
 * - their row in players
 * - their verification links, used verification links, reset links and remember-me tokens
 * - their game state: game day, health, supplies, level
 * - their latest patrol, and their gear, worn and packed
 * - their story: invasion night, the briefings they have had and the story events they have found
 * - their safehouse board: the day's job progress, full-board days and second winds
 * - every login attempt made with their email, from any network
 * - every rate-limit count kept against their email (Accounts::EMAIL_LIMIT_SCOPES)
 *
 * The invite code they signed up with stays spent, so it can't be used again. Its link to the
 * account is cleared, and bin/invite list shows "(account deleted)".
 * Counts kept only against a network, like the reset limit per network, belong to no one
 * player. They stay until they age out.
 */
final class PlayerDeletion
{
    /**
     * Tables with a player_id column. The foreign keys would cascade, but deleting by name
     * gives an exact count and doesn't rely on the cascade.
     */
    private const PLAYER_TABLES = [
        'verification_tokens',
        'used_verification_tokens',
        'password_reset_tokens',
        'remember_tokens',
        'player_state',
        'patrols',
        'player_gear',
        'player_story',
        'player_story_events',
        'player_board',
        'player_bounties',
        'player_runs',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Delete the player, if they still have this id and email.
     *
     * @return array<string, int>|null Rows removed or cleared, by table. Null if the player is
     *     already gone or their email changed, and then nothing is deleted.
     */
    public function delete(Player $player): ?array
    {
        return $this->db->transaction(function (Database $db) use ($player): ?array {
            $emailKey = $db->fetchValue('SELECT email_key FROM players WHERE id = ? FOR UPDATE', [$player->id]);
            if ($emailKey !== EmailAddress::key($player->email)) {
                return null;
            }

            $removed = [];
            foreach (self::PLAYER_TABLES as $table) {
                $removed[$table] = $db->execute('DELETE FROM ' . $table . ' WHERE player_id = ?', [$player->id]);
            }

            $removed['login_attempts'] = (new LoginThrottle($db))->forget($player->email);

            $limits = new RateLimiter($db);
            $removed['rate_limits'] = 0;
            foreach (Accounts::EMAIL_LIMIT_SCOPES as $scope) {
                $removed['rate_limits'] += $limits->forget($scope, EmailAddress::key($player->email));
            }

            $removed['invite_codes'] = $db->execute('UPDATE invite_codes SET used_by = NULL WHERE used_by = ?', [$player->id]);

            $removed['players'] = $db->execute('DELETE FROM players WHERE id = ?', [$player->id]);
            if ($removed['players'] !== 1) {
                throw new \RuntimeException(sprintf('Deleting player %d removed %d rows, not 1. Nothing deleted.', $player->id, $removed['players']));
            }

            return $removed;
        });
    }
}
