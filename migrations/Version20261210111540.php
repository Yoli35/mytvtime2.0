<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210111540 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE movie_additional_overview DROP FOREIGN KEY `FK_6C72BFA88F93B6FC`');
        $this->addSql('ALTER TABLE movie_additional_overview DROP FOREIGN KEY `FK_6C72BFA8953C1C61`');
        $this->addSql('DROP TABLE movie_additional_overview');
        $this->addSql('ALTER TABLE movie_localized_overview DROP locale, CHANGE iso_3166_1 iso_3166_1 VARCHAR(2) NOT NULL, CHANGE iso_639_1 iso_639_1 VARCHAR(2) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE movie_additional_overview (id INT AUTO_INCREMENT NOT NULL, movie_id INT NOT NULL, source_id INT NOT NULL, overview LONGTEXT CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, locale VARCHAR(8) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, INDEX IDX_6C72BFA88F93B6FC (movie_id), INDEX IDX_6C72BFA8953C1C61 (source_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('ALTER TABLE movie_additional_overview ADD CONSTRAINT `FK_6C72BFA88F93B6FC` FOREIGN KEY (movie_id) REFERENCES movie (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE movie_additional_overview ADD CONSTRAINT `FK_6C72BFA8953C1C61` FOREIGN KEY (source_id) REFERENCES source (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE movie_localized_overview ADD locale VARCHAR(8) NOT NULL, CHANGE iso_3166_1 iso_3166_1 VARCHAR(2) DEFAULT NULL, CHANGE iso_639_1 iso_639_1 VARCHAR(2) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
