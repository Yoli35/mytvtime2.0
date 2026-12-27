<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261227180240 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_episode_tmdb_id_locale ON episode');
        $this->addSql('ALTER TABLE episode DROP locale');
        $this->addSql('CREATE UNIQUE INDEX uniq_episode_tmdb_id_locale ON episode (tmdb_id, iso_639_1)');
        $this->addSql('DROP INDEX idx_season_series_number_locale ON season');
        $this->addSql('DROP INDEX uniq_season_tmdb_id_locale ON season');
        $this->addSql('ALTER TABLE season DROP locale');
        $this->addSql('CREATE INDEX idx_season_series_number_locale ON season (series_id, season_number, iso_639_1)');
        $this->addSql('CREATE UNIQUE INDEX uniq_season_tmdb_id_locale ON season (tmdb_id, iso_639_1)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_episode_tmdb_id_locale ON episode');
        $this->addSql('ALTER TABLE episode ADD locale VARCHAR(8) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_episode_tmdb_id_locale ON episode (tmdb_id, locale)');
        $this->addSql('DROP INDEX idx_season_series_number_locale ON season');
        $this->addSql('DROP INDEX uniq_season_tmdb_id_locale ON season');
        $this->addSql('ALTER TABLE season ADD locale VARCHAR(8) NOT NULL');
        $this->addSql('CREATE INDEX idx_season_series_number_locale ON season (series_id, season_number, locale)');
        $this->addSql('CREATE UNIQUE INDEX uniq_season_tmdb_id_locale ON season (tmdb_id, locale)');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
