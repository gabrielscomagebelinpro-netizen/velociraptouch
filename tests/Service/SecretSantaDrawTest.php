<?php

namespace App\Tests\Service;

use App\Entity\SecretSantaEntry;
use App\Entity\SecretSantaRound;
use App\Entity\User;
use App\Service\SecretSantaDraw;
use PHPUnit\Framework\TestCase;

final class SecretSantaDrawTest extends TestCase
{
    public function testEveryParticipantGetsAnotherUniqueParticipant(): void
    {
        $participants = [];
        for ($i = 1; $i <= 12; $i++) {
            $user = (new User())->setFirstName('Membre '.$i)->setLastName('Test');
            $participants[] = new SecretSantaEntry(new SecretSantaRound(), $user);
        }

        SecretSantaDraw::assignRecipients($participants);

        $recipients = [];
        foreach ($participants as $participant) {
            self::assertNotNull($participant->getRecipient());
            self::assertNotSame($participant->getUser(), $participant->getRecipient());
            $recipients[] = spl_object_id($participant->getRecipient());
        }
        self::assertCount(count($participants), array_unique($recipients));
    }

    public function testDrawRequiresAtLeastTwoParticipants(): void
    {
        $participant = new SecretSantaEntry(new SecretSantaRound(), new User());

        $this->expectException(\InvalidArgumentException::class);
        SecretSantaDraw::assignRecipients([$participant]);
    }
}
