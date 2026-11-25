<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 9 : tuiles de l'accueil modifiables. Additive : une table, vide (sans ligne, les valeurs par défaut s'appliquent). */
final class Version20261125030500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tuiles de l accueil : table tuile_accueil (vide)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE tuile_accueil (id INT AUTO_INCREMENT NOT NULL, produit_id INT DEFAULT NULL, role VARCHAR(20) NOT NULL, ordre INT DEFAULT 0 NOT NULL, active TINYINT(1) DEFAULT 1 NOT NULL, titre VARCHAR(120) DEFAULT NULL, texte VARCHAR(255) DEFAULT NULL, libelle_bouton VARCHAR(60) DEFAULT NULL, lien VARCHAR(20) DEFAULT NULL, image VARCHAR(255) DEFAULT NULL, image_alt VARCHAR(255) DEFAULT NULL, video VARCHAR(255) DEFAULT NULL, point_x INT DEFAULT 50 NOT NULL, point_y INT DEFAULT 50 NOT NULL, UNIQUE INDEX UNIQ_2C955C7657698A6A (role), INDEX IDX_2C955C76F347EFB (produit_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE tuile_accueil ADD CONSTRAINT FK_2C955C76F347EFB FOREIGN KEY (produit_id) REFERENCES produit (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE tuile_accueil');
    }
}
