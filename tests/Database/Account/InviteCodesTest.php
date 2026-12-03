<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\Rules;
use FreeCountry\Tests\Support\AccountTestCase;

final class InviteCodesTest extends AccountTestCase
{
    public function testMakesCodesThatAreStoredOnlyAsHashes(): void
    {
        $codes = (new InviteCodes($this->db))->create(3, 'For the playtest', $this->now);

        self::assertCount(3, $codes);
        self::assertSame(3, $this->rows('invite_codes'));
        foreach ($codes as $code) {
            self::assertNull($this->db->fetchValue('SELECT id FROM invite_codes WHERE code_hash = ?', [$code]));
            self::assertNotNull($this->db->fetchValue('SELECT id FROM invite_codes WHERE code_hash = ?', [InviteCodes::hash($code)]));
        }
    }

    public function testAGoodCodeChecksOutHoweverItIsTyped(): void
    {
        $code = $this->invite();
        $invites = new InviteCodes($this->db);

        self::assertNull($invites->check($code, $this->now)['problem']);
        self::assertNotNull($invites->check(strtolower(str_replace('-', ' ', $code)), $this->now)['id']);
    }

    public function testRefusesUnknownCodesPlainly(): void
    {
        $invites = new InviteCodes($this->db);

        self::assertSame('Enter your invite code.', $invites->check('  ', $this->now)['problem']);
        self::assertSame('That code doesn\'t exist. Check it and try again.', $invites->check('AAAA-BBBB-CCCC', $this->now)['problem']);
    }

    public function testACodeWorksOnce(): void
    {
        $code = $this->invite();
        $player = $this->makePlayer();
        $invites = new InviteCodes($this->db);
        $id = $invites->check($code, $this->now)['id'];
        self::assertNotNull($id);

        self::assertTrue($invites->spend($id, $player->id, $this->now));
        self::assertFalse($invites->spend($id, $player->id, $this->now), 'A second spend fails.');
        self::assertSame('That code has already been used.', $invites->check($code, $this->now)['problem']);
    }

    public function testACodeExpiresAfterThirtyDays(): void
    {
        $code = $this->invite();
        $invites = new InviteCodes($this->db);

        $this->advance(Rules::INVITE_LIFETIME_SECONDS - 1);
        self::assertNull($invites->check($code, $this->now)['problem']);

        $this->advance(1);
        self::assertSame('That code has expired.', $invites->check($code, $this->now)['problem']);

        $id = $this->db->fetchValue('SELECT id FROM invite_codes');
        self::assertIsInt($id);
        self::assertFalse($invites->spend($id, $this->makePlayer()->id, $this->now), 'An expired code can\'t be spent.');
    }

    public function testListsEveryCodeWithItsStatus(): void
    {
        $invites = new InviteCodes($this->db);
        $used = $this->invite();
        $this->advance(60);
        $this->invite();
        $usedId = $invites->check($used, $this->now)['id'];
        self::assertNotNull($usedId);
        $invites->spend($usedId, $this->makePlayer(name: 'Bea')->id, $this->now);
        $this->advance(60);
        (new InviteCodes($this->db))->create(1, 'Late', $this->now->modify('-31 days'));

        $list = $invites->all($this->now);

        self::assertSame(['expired', 'unused', 'used'], array_column($list, 'status'));
        self::assertSame('Bea', $list[2]['used_by']);
        self::assertSame(substr(InviteCodes::normalize($used), 0, 4), $list[2]['hint']);
    }

    public function testRefusesBadCountsAndLongNotes(): void
    {
        $invites = new InviteCodes($this->db);

        foreach ([0, 101] as $count) {
            try {
                $invites->create($count, '', $this->now);
                self::fail('Expected a refusal.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('1 to 100', $exception->getMessage());
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        $invites->create(1, str_repeat('x', 101), $this->now);
    }
}
