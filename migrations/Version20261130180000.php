<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les inscriptions et le tirage du Secret Santa';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE secret_santa_rounds (id INT NOT NULL, registration_deadline DATETIME DEFAULT NULL, drawn_at DATETIME DEFAULT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE secret_santa_entries (id INT AUTO_INCREMENT NOT NULL, round_id INT NOT NULL, user_id INT NOT NULL, recipient_id INT DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX unique_secret_santa_round_user (round_id, user_id), UNIQUE INDEX unique_secret_santa_round_recipient (round_id, recipient_id), INDEX IDX_SECRET_SANTA_ROUND (round_id), INDEX IDX_SECRET_SANTA_USER (user_id), INDEX IDX_SECRET_SANTA_RECIPIENT (recipient_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE secret_santa_entries ADD CONSTRAINT FK_SECRET_SANTA_ROUND FOREIGN KEY (round_id) REFERENCES secret_santa_rounds (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE secret_santa_entries ADD CONSTRAINT FK_SECRET_SANTA_USER FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE secret_santa_entries ADD CONSTRAINT FK_SECRET_SANTA_RECIPIENT FOREIGN KEY (recipient_id) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE secret_santa_entries DROP FOREIGN KEY FK_SECRET_SANTA_ROUND');
        $this->addSql('ALTER TABLE secret_santa_entries DROP FOREIGN KEY FK_SECRET_SANTA_USER');
        $this->addSql('ALTER TABLE secret_santa_entries DROP FOREIGN KEY FK_SECRET_SANTA_RECIPIENT');
        $this->addSql('DROP TABLE secret_santa_entries');
        $this->addSql('DROP TABLE secret_santa_rounds');
    }
}
