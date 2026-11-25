<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 7 : photos multiples des cookies. Additive : une table, vide. La photo actuelle (produit.image) reste utilisée tant qu'aucune ligne n'existe. */
final class Version20261125024500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Photos multiples : table produit_image (vide)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE produit_image (id INT AUTO_INCREMENT NOT NULL, produit_id INT NOT NULL, fichier VARCHAR(255) NOT NULL, texte_alternatif VARCHAR(255) NOT NULL, ordre INT DEFAULT 0 NOT NULL, principale TINYINT(1) DEFAULT 0 NOT NULL, INDEX IDX_F5A163CBF347EFB (produit_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE produit_image ADD CONSTRAINT FK_F5A163CBF347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE produit_image');
    }
}
