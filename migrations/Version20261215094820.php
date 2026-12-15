<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215094820 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Followed people (user_followed_people), people.birthday nullable';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE user_followed_people (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, people_id INT NOT NULL, UNIQUE INDEX user_people_unique (user_id, people_id), INDEX IDX_1F3643E4A76ED395 (user_id), INDEX IDX_1F3643E43147C936 (people_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE user_followed_people ADD CONSTRAINT FK_1F3643E4A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_followed_people ADD CONSTRAINT FK_1F3643E43147C936 FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE people CHANGE birthday birthday DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_followed_people DROP FOREIGN KEY FK_1F3643E4A76ED395');
        $this->addSql('ALTER TABLE user_followed_people DROP FOREIGN KEY FK_1F3643E43147C936');
        $this->addSql('DROP TABLE user_followed_people');
        $this->addSql('ALTER TABLE people CHANGE birthday birthday DATE NOT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
