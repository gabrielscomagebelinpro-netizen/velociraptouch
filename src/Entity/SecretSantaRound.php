<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'secret_santa_rounds')]
class SecretSantaRound
{
    public const ID = 1;

    #[ORM\Id, ORM\Column]
    private int $id = self::ID;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $registrationDeadline = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $drawnAt = null;

    public function getId(): int { return $this->id; }
    public function getRegistrationDeadline(): ?\DateTimeImmutable { return $this->registrationDeadline; }
    public function setRegistrationDeadline(?\DateTimeImmutable $registrationDeadline): self { $this->registrationDeadline = $registrationDeadline; return $this; }
    public function getDrawnAt(): ?\DateTimeImmutable { return $this->drawnAt; }
    public function setDrawnAt(?\DateTimeImmutable $drawnAt): self { $this->drawnAt = $drawnAt; return $this; }
}
