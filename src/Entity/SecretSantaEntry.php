<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: \App\Repository\SecretSantaEntryRepository::class)]
#[ORM\Table(name: 'secret_santa_entries')]
#[ORM\UniqueConstraint(name: 'unique_secret_santa_round_user', columns: ['round_id', 'user_id'])]
#[ORM\UniqueConstraint(name: 'unique_secret_santa_round_recipient', columns: ['round_id', 'recipient_id'])]
class SecretSantaEntry
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SecretSantaRound::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SecretSantaRound $round;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $recipient = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(SecretSantaRound $round, User $user)
    {
        $this->round = $round;
        $this->user = $user;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRound(): SecretSantaRound { return $this->round; }
    public function getUser(): User { return $this->user; }
    public function getRecipient(): ?User { return $this->recipient; }
    public function setRecipient(?User $recipient): self { $this->recipient = $recipient; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
