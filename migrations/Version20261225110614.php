<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225110614 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Пользователи, расписания и записи';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, phone VARCHAR(20) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9444F97DD ON app_user (phone)');
        $this->addSql('CREATE TABLE booking (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, starts_at DATETIME NOT NULL, created_at DATETIME NOT NULL, cancelled_at DATETIME DEFAULT NULL, webhook_status VARCHAR(255) NOT NULL, schedule_id INTEGER NOT NULL, client_id INTEGER NOT NULL, CONSTRAINT FK_E00CEDDEA40BC2D5 FOREIGN KEY (schedule_id) REFERENCES schedule (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_E00CEDDE19EB6921 FOREIGN KEY (client_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX booking_slot ON booking (schedule_id, starts_at)');
        // Условие WHERE добавлено вручную: Doctrine не создаёт частичные индексы для SQLite.
        // Без него клиент не смог бы снова записаться на время, которое раньше отменил.
        $this->addSql('CREATE UNIQUE INDEX booking_active_unique ON booking (schedule_id, client_id, starts_at) WHERE cancelled_at IS NULL');
        $this->addSql('CREATE INDEX IDX_E00CEDDEA40BC2D5 ON booking (schedule_id)');
        $this->addSql('CREATE INDEX IDX_E00CEDDE19EB6921 ON booking (client_id)');
        $this->addSql('CREATE TABLE schedule (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, business_name VARCHAR(150) DEFAULT NULL, slug VARCHAR(20) DEFAULT NULL, format VARCHAR(255) NOT NULL, capacity INTEGER NOT NULL, working_hours CLOB NOT NULL, owner_id INTEGER NOT NULL, CONSTRAINT FK_5A3811FB7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5A3811FB989D9B62 ON schedule (slug)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5A3811FB7E3C61F9 ON schedule (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE booking');
        $this->addSql('DROP TABLE schedule');
        $this->addSql('DROP TABLE app_user');
    }
}
