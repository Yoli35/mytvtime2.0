<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261226163320 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE episode_translations (id INT AUTO_INCREMENT NOT NULL, iso_639_1 VARCHAR(2) NOT NULL, name VARCHAR(255) DEFAULT NULL, overview LONGTEXT DEFAULT NULL, still_path VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE season_translations (id INT AUTO_INCREMENT NOT NULL, iso_639_1 VARCHAR(2) NOT NULL, tmdb_id INT NOT NULL, name VARCHAR(255) DEFAULT NULL, overview LONGTEXT DEFAULT NULL, poster_path VARCHAR(255) DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE series_translations (id INT AUTO_INCREMENT NOT NULL, iso_639_1 VARCHAR(2) NOT NULL, tmdb_id INT NOT NULL, name VARCHAR(255) DEFAULT NULL, overview LONGTEXT DEFAULT NULL, poster_path VARCHAR(255) DEFAULT NULL, backdrop_path VARCHAR(255) DEFAULT NULL, updated_at DATETIME NOT NULL, air_at TIME DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE episode ADD iso_639_1 VARCHAR(2) DEFAULT NULL, ADD iso_3166_1 VARCHAR(2) DEFAULT NULL');
        $this->addSql('ALTER TABLE season ADD iso_639_1 VARCHAR(2) DEFAULT NULL, ADD iso_3166_1 VARCHAR(2) DEFAULT NULL');
        $this->addSql('ALTER TABLE series ADD iso_639_1 VARCHAR(2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE episode_translations');
        $this->addSql('DROP TABLE season_translations');
        $this->addSql('DROP TABLE series_translations');
        $this->addSql('ALTER TABLE episode DROP iso_639_1, DROP iso_3166_1');
        $this->addSql('ALTER TABLE season DROP iso_639_1, DROP iso_3166_1');
        $this->addSql('ALTER TABLE series DROP iso_639_1');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
