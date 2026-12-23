<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261223094208 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE user_message (id INT AUTO_INCREMENT NOT NULL, subject VARCHAR(255) NOT NULL, content LONGTEXT NOT NULL, no_reply TINYINT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, read_at DATETIME DEFAULT NULL, sender_id INT DEFAULT NULL, recipient_id INT NOT NULL, reply_to_id INT DEFAULT NULL, INDEX idx_user_message_recipient_read (recipient_id, read_at), INDEX IDX_EEB02E75F624B39D (sender_id), INDEX IDX_EEB02E75E92F8F78 (recipient_id), INDEX IDX_EEB02E75FFDF7169 (reply_to_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE user_message ADD CONSTRAINT FK_EEB02E75F624B39D FOREIGN KEY (sender_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE user_message ADD CONSTRAINT FK_EEB02E75E92F8F78 FOREIGN KEY (recipient_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_message ADD CONSTRAINT FK_EEB02E75FFDF7169 FOREIGN KEY (reply_to_id) REFERENCES user_message (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_message DROP FOREIGN KEY FK_EEB02E75F624B39D');
        $this->addSql('ALTER TABLE user_message DROP FOREIGN KEY FK_EEB02E75E92F8F78');
        $this->addSql('ALTER TABLE user_message DROP FOREIGN KEY FK_EEB02E75FFDF7169');
        $this->addSql('DROP TABLE user_message');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
