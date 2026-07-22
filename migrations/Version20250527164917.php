<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250527164917 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_service_access DROP FOREIGN KEY FK_API_SERVICE_ACCESS_USER');
        $this->addSql('ALTER TABLE api_service_access ADD CONSTRAINT FK_DC088CDCA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE api_service_access RENAME INDEX idx_api_service_access_user_id TO IDX_DC088CDCA76ED395');
        $this->addSql('ALTER TABLE email_verification_token DROP FOREIGN KEY FK_EMAIL_VERIFICATION_USER');
        $this->addSql('ALTER TABLE email_verification_token ADD CONSTRAINT FK_C4995C67A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE email_verification_token RENAME INDEX idx_email_verification_user TO IDX_C4995C67A76ED395');
        $this->addSql('ALTER TABLE user CHANGE is_verified is_verified TINYINT(1) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE email_verification_token DROP FOREIGN KEY FK_C4995C67A76ED395');
        $this->addSql('ALTER TABLE email_verification_token ADD CONSTRAINT FK_EMAIL_VERIFICATION_USER FOREIGN KEY (user_id) REFERENCES user (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE email_verification_token RENAME INDEX idx_c4995c67a76ed395 TO IDX_EMAIL_VERIFICATION_USER');
        $this->addSql('ALTER TABLE api_service_access DROP FOREIGN KEY FK_DC088CDCA76ED395');
        $this->addSql('ALTER TABLE api_service_access ADD CONSTRAINT FK_API_SERVICE_ACCESS_USER FOREIGN KEY (user_id) REFERENCES user (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE api_service_access RENAME INDEX idx_dc088cdca76ed395 TO IDX_API_SERVICE_ACCESS_USER_ID');
        $this->addSql('ALTER TABLE `user` CHANGE is_verified is_verified TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
