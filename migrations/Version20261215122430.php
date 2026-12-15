<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215122430 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE filming_location ADD added_by_user_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE filming_location ADD CONSTRAINT FK_4FE57535CA792C6B FOREIGN KEY (added_by_user_id) REFERENCES user (id)');
        $this->addSql('CREATE INDEX IDX_4FE57535CA792C6B ON filming_location (added_by_user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE filming_location DROP FOREIGN KEY FK_4FE57535CA792C6B');
        $this->addSql('DROP INDEX IDX_4FE57535CA792C6B ON filming_location');
        $this->addSql('ALTER TABLE filming_location DROP added_by_user_id');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
