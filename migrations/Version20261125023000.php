<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lot 8 : FAQ éditable. Additive : une table, vide. */
final class Version20261125023000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'FAQ editable : table faq_entree (vide)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE faq_entree (id INT AUTO_INCREMENT NOT NULL, rubrique VARCHAR(30) NOT NULL, question VARCHAR(255) NOT NULL, reponse LONGTEXT NOT NULL, ordre INT DEFAULT 0 NOT NULL, publiee TINYINT(1) DEFAULT 0 NOT NULL, relue_par_la_patissiere TINYINT(1) DEFAULT 0 NOT NULL, date_modification DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE faq_entree');
    }
}
