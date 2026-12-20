<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261219080942 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprimer un plan détache ses échéances (ON DELETE SET NULL) au lieu d\'échouer';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE medical_event DROP FOREIGN KEY `FK_E4851F7AE9BE255`');
        $this->addSql('ALTER TABLE medical_event ADD CONSTRAINT FK_E4851F7AE9BE255 FOREIGN KEY (medical_plan_id) REFERENCES medical_plan (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE medical_event DROP FOREIGN KEY FK_E4851F7AE9BE255');
        $this->addSql('ALTER TABLE medical_event ADD CONSTRAINT `FK_E4851F7AE9BE255` FOREIGN KEY (medical_plan_id) REFERENCES medical_plan (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
    }
}
