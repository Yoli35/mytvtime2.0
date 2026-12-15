<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215124010 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE point_of_interest ADD addy_by_user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE point_of_interest ADD CONSTRAINT FK_E67AD3591A9EF3D3 FOREIGN KEY (addy_by_user_id) REFERENCES user (id)');
        $this->addSql('CREATE INDEX IDX_E67AD3591A9EF3D3 ON point_of_interest (addy_by_user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE point_of_interest DROP FOREIGN KEY FK_E67AD3591A9EF3D3');
        $this->addSql('DROP INDEX IDX_E67AD3591A9EF3D3 ON point_of_interest');
        $this->addSql('ALTER TABLE point_of_interest DROP addy_by_user_id');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
