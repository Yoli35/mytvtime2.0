<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210130804 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Movie localized overviews: last known TMDB version (tmdb_overview), updated_at NOT NULL';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('UPDATE movie_localized_overview SET updated_at = NOW() WHERE updated_at IS NULL');
        $this->addSql('ALTER TABLE movie_localized_overview ADD tmdb_overview LONGTEXT DEFAULT NULL, CHANGE updated_at updated_at DATETIME NOT NULL');
        // Les résumés existants sont considérés comme issus de TMDB (non manuels)
        $this->addSql('UPDATE movie_localized_overview SET tmdb_overview = overview');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE movie_localized_overview DROP tmdb_overview, CHANGE updated_at updated_at DATETIME DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
