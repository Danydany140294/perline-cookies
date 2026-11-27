<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 14 : mise à la une des cookies (carrousel de la page des cookies). Additive : deux colonnes, faux / vide par défaut. */
final class Version20261125040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Produit : mis_en_avant (faux par défaut), ordre_mise_en_avant (facultatif)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit ADD mis_en_avant TINYINT(1) DEFAULT 0 NOT NULL, ADD ordre_mise_en_avant SMALLINT UNSIGNED DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE produit DROP mis_en_avant, DROP ordre_mise_en_avant');
    }
}
