<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215103323 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'People credits cache (people_credit)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE people_credit (id INT AUTO_INCREMENT NOT NULL, credit_id VARCHAR(32) NOT NULL, credit_type VARCHAR(8) NOT NULL, media_type VARCHAR(8) NOT NULL, media_tmdb_id INT NOT NULL, title VARCHAR(255) NOT NULL, original_title VARCHAR(255) DEFAULT NULL, character_name VARCHAR(255) DEFAULT NULL, job VARCHAR(128) DEFAULT NULL, department VARCHAR(64) DEFAULT NULL, episode_count INT DEFAULT NULL, genre_ids JSON DEFAULT NULL, poster_path VARCHAR(64) DEFAULT NULL, date DATE DEFAULT NULL, media_status VARCHAR(32) DEFAULT NULL, next_episode_date DATE DEFAULT NULL, next_season_number INT DEFAULT NULL, next_episode_number INT DEFAULT NULL, fetched_at DATETIME NOT NULL, people_id INT NOT NULL, INDEX people_credit_date (date), INDEX people_credit_next_episode_date (next_episode_date), UNIQUE INDEX people_credit_unique (people_id, credit_id), INDEX IDX_6AD64C143147C936 (people_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE people_credit ADD CONSTRAINT FK_6AD64C143147C936 FOREIGN KEY (people_id) REFERENCES people (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE people_credit DROP FOREIGN KEY FK_6AD64C143147C936');
        $this->addSql('DROP TABLE people_credit');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
