<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210092846 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE movie_localized_overview ADD updated_at DATETIME DEFAULT NULL, ADD iso_3166_1 VARCHAR(2) DEFAULT NULL, ADD iso_639_1 VARCHAR(2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE movie_localized_overview DROP updated_at, DROP iso_3166_1, DROP iso_639_1');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
