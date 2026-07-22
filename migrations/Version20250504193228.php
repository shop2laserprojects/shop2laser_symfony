<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250504193228 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE api_credential (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, service VARCHAR(50) NOT NULL, username VARCHAR(255) NOT NULL, encrypted_password VARCHAR(1000) NOT NULL, additional_params JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', ctime DATETIME NOT NULL, mtime DATETIME NOT NULL, INDEX IDX_C2D5615AA76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE grid (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, laser_id VARCHAR(36) DEFAULT NULL, name VARCHAR(255) NOT NULL, work_surface_width DOUBLE PRECISION NOT NULL, work_surface_height DOUBLE PRECISION NOT NULL, start_margin_top DOUBLE PRECISION NOT NULL, start_margin_left DOUBLE PRECISION NOT NULL, columns_max INT NOT NULL, rows_max INT NOT NULL, column_margin DOUBLE PRECISION NOT NULL, row_margin DOUBLE PRECISION NOT NULL, product_orientation VARCHAR(255) NOT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, INDEX IDX_2E20D937A76ED395 (user_id), INDEX IDX_2E20D9374BF5DEAB (laser_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE grid_product (grid_id VARCHAR(36) NOT NULL, product_id VARCHAR(36) NOT NULL, INDEX IDX_6F0C6D712CF16895 (grid_id), INDEX IDX_6F0C6D714584665A (product_id), PRIMARY KEY(grid_id, product_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE image (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, filename VARCHAR(255) NOT NULL, ctime DATETIME NOT NULL, mtime DATETIME NOT NULL, INDEX IDX_C53D045FA76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE laser (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, work_surface_width DOUBLE PRECISION NOT NULL, work_surface_height DOUBLE PRECISION NOT NULL, export_folder VARCHAR(255) NOT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, INDEX IDX_E94CA4CCA76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE `order` (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, status VARCHAR(255) NOT NULL, channel VARCHAR(255) NOT NULL, channel_name VARCHAR(255) DEFAULT NULL, order_id VARCHAR(255) NOT NULL, external_reference VARCHAR(255) DEFAULT NULL, firstname VARCHAR(255) NOT NULL, lastname VARCHAR(255) NOT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, INDEX IDX_F5299398A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE order_position (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, order_id VARCHAR(36) NOT NULL, product_id VARCHAR(36) DEFAULT NULL, task_id VARCHAR(36) DEFAULT NULL, text VARCHAR(255) DEFAULT NULL, color VARCHAR(255) DEFAULT NULL, font VARCHAR(255) DEFAULT NULL, size VARCHAR(255) DEFAULT NULL, icon VARCHAR(255) DEFAULT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, elements JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', INDEX IDX_A7D40644A76ED395 (user_id), INDEX IDX_A7D406448D9F6D38 (order_id), INDEX IDX_A7D406444584665A (product_id), INDEX IDX_A7D406448DB60186 (task_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE password_reset_token (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, token VARCHAR(255) NOT NULL, expires_at DATETIME NOT NULL, INDEX IDX_6B7BA4B6A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE product (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, width DOUBLE PRECISION NOT NULL, height DOUBLE PRECISION NOT NULL, elements JSON NOT NULL COMMENT \'(DC2Type:json)\', mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, product_type VARCHAR(255) NOT NULL, external_id INT DEFAULT NULL, external_article_number VARCHAR(255) DEFAULT NULL, sides INT NOT NULL, work_area_width DOUBLE PRECISION DEFAULT NULL, work_area_height DOUBLE PRECISION DEFAULT NULL, work_area_offset_top DOUBLE PRECISION DEFAULT NULL, work_area_offset_border DOUBLE PRECISION DEFAULT NULL, INDEX IDX_D34A04ADA76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE subscription (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, plan VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, stripe_customer_id VARCHAR(255) DEFAULT NULL, stripe_subscription_id VARCHAR(255) DEFAULT NULL, current_period_start DATETIME NOT NULL, current_period_end DATETIME NOT NULL, used_engravings_count INT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, cancel_at_period_end TINYINT(1) DEFAULT NULL, UNIQUE INDEX UNIQ_A3C664D3A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE task (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, grid_id VARCHAR(36) NOT NULL, status VARCHAR(255) NOT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, processed_at DATETIME DEFAULT NULL, INDEX IDX_527EDB25A76ED395 (user_id), INDEX IDX_527EDB252CF16895 (grid_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE `user` (uuid VARCHAR(36) NOT NULL, email_address VARCHAR(255) NOT NULL, company_name VARCHAR(255) DEFAULT NULL, password VARCHAR(255) NOT NULL, billing_street VARCHAR(255) DEFAULT NULL, billing_zip_code VARCHAR(10) DEFAULT NULL, billing_city VARCHAR(255) DEFAULT NULL, billing_country VARCHAR(255) DEFAULT NULL, vat_id VARCHAR(30) DEFAULT NULL, failed_login_attempts INT NOT NULL, last_login_time DATETIME DEFAULT NULL, mtime DATETIME NOT NULL, ctime DATETIME NOT NULL, roles JSON NOT NULL COMMENT \'(DC2Type:json)\', UNIQUE INDEX UNIQ_8D93D649B08E074E (email_address), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', available_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', delivered_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_75EA56E0FB7336F0 (queue_name), INDEX IDX_75EA56E0E3BD61CE (available_at), INDEX IDX_75EA56E016BA31DB (delivered_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE api_credential ADD CONSTRAINT FK_C2D5615AA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE grid ADD CONSTRAINT FK_2E20D937A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE grid ADD CONSTRAINT FK_2E20D9374BF5DEAB FOREIGN KEY (laser_id) REFERENCES laser (uuid)');
        $this->addSql('ALTER TABLE grid_product ADD CONSTRAINT FK_6F0C6D712CF16895 FOREIGN KEY (grid_id) REFERENCES grid (uuid)');
        $this->addSql('ALTER TABLE grid_product ADD CONSTRAINT FK_6F0C6D714584665A FOREIGN KEY (product_id) REFERENCES product (uuid)');
        $this->addSql('ALTER TABLE image ADD CONSTRAINT FK_C53D045FA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE laser ADD CONSTRAINT FK_E94CA4CCA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE `order` ADD CONSTRAINT FK_F5299398A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_position ADD CONSTRAINT FK_A7D40644A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE order_position ADD CONSTRAINT FK_A7D406448D9F6D38 FOREIGN KEY (order_id) REFERENCES `order` (uuid)');
        $this->addSql('ALTER TABLE order_position ADD CONSTRAINT FK_A7D406444584665A FOREIGN KEY (product_id) REFERENCES product (uuid)');
        $this->addSql('ALTER TABLE order_position ADD CONSTRAINT FK_A7D406448DB60186 FOREIGN KEY (task_id) REFERENCES task (uuid)');
        $this->addSql('ALTER TABLE password_reset_token ADD CONSTRAINT FK_6B7BA4B6A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE product ADD CONSTRAINT FK_D34A04ADA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D3A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE task ADD CONSTRAINT FK_527EDB25A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE task ADD CONSTRAINT FK_527EDB252CF16895 FOREIGN KEY (grid_id) REFERENCES grid (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_credential DROP FOREIGN KEY FK_C2D5615AA76ED395');
        $this->addSql('ALTER TABLE grid DROP FOREIGN KEY FK_2E20D937A76ED395');
        $this->addSql('ALTER TABLE grid DROP FOREIGN KEY FK_2E20D9374BF5DEAB');
        $this->addSql('ALTER TABLE grid_product DROP FOREIGN KEY FK_6F0C6D712CF16895');
        $this->addSql('ALTER TABLE grid_product DROP FOREIGN KEY FK_6F0C6D714584665A');
        $this->addSql('ALTER TABLE image DROP FOREIGN KEY FK_C53D045FA76ED395');
        $this->addSql('ALTER TABLE laser DROP FOREIGN KEY FK_E94CA4CCA76ED395');
        $this->addSql('ALTER TABLE `order` DROP FOREIGN KEY FK_F5299398A76ED395');
        $this->addSql('ALTER TABLE order_position DROP FOREIGN KEY FK_A7D40644A76ED395');
        $this->addSql('ALTER TABLE order_position DROP FOREIGN KEY FK_A7D406448D9F6D38');
        $this->addSql('ALTER TABLE order_position DROP FOREIGN KEY FK_A7D406444584665A');
        $this->addSql('ALTER TABLE order_position DROP FOREIGN KEY FK_A7D406448DB60186');
        $this->addSql('ALTER TABLE password_reset_token DROP FOREIGN KEY FK_6B7BA4B6A76ED395');
        $this->addSql('ALTER TABLE product DROP FOREIGN KEY FK_D34A04ADA76ED395');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D3A76ED395');
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB25A76ED395');
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB252CF16895');
        $this->addSql('DROP TABLE api_credential');
        $this->addSql('DROP TABLE grid');
        $this->addSql('DROP TABLE grid_product');
        $this->addSql('DROP TABLE image');
        $this->addSql('DROP TABLE laser');
        $this->addSql('DROP TABLE `order`');
        $this->addSql('DROP TABLE order_position');
        $this->addSql('DROP TABLE password_reset_token');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE subscription');
        $this->addSql('DROP TABLE task');
        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE messenger_messages');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
