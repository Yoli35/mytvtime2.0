<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221121526 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_episode_notification DROP FOREIGN KEY `FK_78BEF51481ADECC6`');
        $this->addSql('ALTER TABLE user_episode_notification DROP FOREIGN KEY `FK_78BEF514A76ED395`');
        $this->addSql('DROP TABLE episode_notification');
        $this->addSql('DROP TABLE user_episode_notification');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE episode_notification (id INT AUTO_INCREMENT NOT NULL, episode_id INT DEFAULT NULL, message VARCHAR(255) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_unicode_ci`, create_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('CREATE TABLE user_episode_notification (id INT AUTO_INCREMENT NOT NULL, validated_at DATETIME DEFAULT NULL, user_id INT NOT NULL, episode_notification_id INT NOT NULL, INDEX IDX_78BEF51481ADECC6 (episode_notification_id), INDEX IDX_78BEF514A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB COMMENT = \'\' ');
        $this->addSql('ALTER TABLE user_episode_notification ADD CONSTRAINT `FK_78BEF51481ADECC6` FOREIGN KEY (episode_notification_id) REFERENCES episode_notification (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE user_episode_notification ADD CONSTRAINT `FK_78BEF514A76ED395` FOREIGN KEY (user_id) REFERENCES user (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
