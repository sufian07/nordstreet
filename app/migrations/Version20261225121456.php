<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225121456 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Staff, their working hours and bookings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE booking (id INT AUTO_INCREMENT NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, active TINYINT DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, token_hash VARCHAR(64) NOT NULL, customer_name VARCHAR(100) NOT NULL, customer_email VARCHAR(180) NOT NULL, customer_timezone VARCHAR(64) NOT NULL, note VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL, staff_id INT NOT NULL, UNIQUE INDEX UNIQ_E00CEDDEB3BC57DA (token_hash), UNIQUE INDEX one_active_booking_per_slot (staff_id, starts_at, active), INDEX IDX_E00CEDDED4D57CD (staff_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE staff_member (id INT AUTO_INCREMENT NOT NULL, password VARCHAR(255) NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(60) NOT NULL, email VARCHAR(180) NOT NULL, timezone VARCHAR(64) NOT NULL, `admin` TINYINT NOT NULL, slot_minutes INT NOT NULL, UNIQUE INDEX UNIQ_759948C3989D9B62 (slug), UNIQUE INDEX UNIQ_759948C3E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE working_hours (id INT AUTO_INCREMENT NOT NULL, weekday SMALLINT NOT NULL, opens SMALLINT NOT NULL, closes SMALLINT NOT NULL, staff_id INT NOT NULL, UNIQUE INDEX UNIQ_D72CDC3DD4D57CD4B8ED78F (staff_id, weekday), INDEX IDX_D72CDC3DD4D57CD (staff_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE booking ADD FOREIGN KEY (staff_id) REFERENCES staff_member (id)');
        $this->addSql('ALTER TABLE working_hours ADD FOREIGN KEY (staff_id) REFERENCES staff_member (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE booking, working_hours, staff_member');
    }
}
