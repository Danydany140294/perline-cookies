<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 4 : fiche détaillée du produit (ingrédients, poids, conservation, conseils). Additive : quatre colonnes facultatives, toutes vides. */
final class Version20261125020400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fiche detaillee du produit : ingredients, poids_grammes, conservation, conseils (colonnes facultatives)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD ingredients LONGTEXT DEFAULT NULL, ADD poids_grammes SMALLINT UNSIGNED DEFAULT NULL, ADD conservation VARCHAR(255) DEFAULT NULL, ADD conseils LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit DROP ingredients, DROP poids_grammes, DROP conservation, DROP conseils');
    }
}
