<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 5 : nouveauté, édition limitée, disponibilité par dates (produits saisonniers). Additive : quatre colonnes, vides / faux par défaut. */
final class Version20261125021500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produit : nouveaute_jusqu_au, edition_limitee, disponible_du, disponible_jusqu_au (colonnes facultatives)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD nouveaute_jusqu_au DATE DEFAULT NULL, ADD edition_limitee TINYINT(1) DEFAULT 0 NOT NULL, ADD disponible_du DATE DEFAULT NULL, ADD disponible_jusqu_au DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit DROP nouveaute_jusqu_au, DROP edition_limitee, DROP disponible_du, DROP disponible_jusqu_au');
    }
}
