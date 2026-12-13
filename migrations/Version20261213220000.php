<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Commande sans compte (achat invité, plan n° 43/44). Additive : colonnes vides par défaut, aucune donnée touchée. */
final class Version20261213220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commande : e-mail, nom et téléphone du client sans compte ; empreinte et expiration du lien de suivi';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE commande ADD email_invite VARCHAR(180) DEFAULT NULL, ADD nom_invite VARCHAR(150) DEFAULT NULL, ADD telephone_invite VARCHAR(20) DEFAULT NULL, ADD jeton_suivi_empreinte VARCHAR(64) DEFAULT NULL, ADD jeton_suivi_expire_le DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6EEAA67D9F292B7D ON commande (jeton_suivi_empreinte)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_6EEAA67D9F292B7D ON commande');
        $this->addSql('ALTER TABLE commande DROP email_invite, DROP nom_invite, DROP telephone_invite, DROP jeton_suivi_empreinte, DROP jeton_suivi_expire_le');
    }
}
