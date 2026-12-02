<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202154305 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE billet (id INT AUTO_INCREMENT NOT NULL, prix_unitaire INT NOT NULL, statut VARCHAR(255) NOT NULL, verrou_actif TINYINT DEFAULT NULL, code_qr VARCHAR(64) NOT NULL, commande_id INT NOT NULL, representation_id INT NOT NULL, place_id INT NOT NULL, tarif_id INT NOT NULL, UNIQUE INDEX uniq_billet_code_qr (code_qr), UNIQUE INDEX uniq_billet_place_active (representation_id, place_id, verrou_actif), INDEX IDX_1F034AF682EA2E54 (commande_id), INDEX IDX_1F034AF646CE82F4 (representation_id), INDEX IDX_1F034AF6DA6A219 (place_id), INDEX IDX_1F034AF6357C0A59 (tarif_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE commande (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(40) NOT NULL, canal VARCHAR(255) NOT NULL, statut VARCHAR(255) NOT NULL, montant_total INT NOT NULL, expires_at DATETIME DEFAULT NULL, payee_at DATETIME DEFAULT NULL, annulee_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, client_id INT DEFAULT NULL, vendeur_id INT DEFAULT NULL, UNIQUE INDEX uniq_commande_reference (reference), INDEX IDX_6EEAA67D19EB6921 (client_id), INDEX IDX_6EEAA67D858C065E (vendeur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE configuration_salle (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, capacite_totale INT NOT NULL, est_defaut TINYINT NOT NULL, salle_id INT NOT NULL, INDEX IDX_D096B889DC304035 (salle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE evenement (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(180) NOT NULL, description LONGTEXT NOT NULL, categorie VARCHAR(255) NOT NULL, duree_minutes INT NOT NULL, affiche_url VARCHAR(255) DEFAULT NULL, actif TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE paiement (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(255) NOT NULL, mode VARCHAR(255) NOT NULL, montant INT NOT NULL, statut VARCHAR(255) NOT NULL, reference_externe VARCHAR(80) DEFAULT NULL, created_at DATETIME NOT NULL, commande_id INT NOT NULL, INDEX IDX_B1DC7A1E82EA2E54 (commande_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE place (id INT AUTO_INCREMENT NOT NULL, rangee VARCHAR(10) DEFAULT NULL, numero INT NOT NULL, code VARCHAR(30) NOT NULL, pos_x INT NOT NULL, pos_y INT NOT NULL, zone_id INT NOT NULL, UNIQUE INDEX uniq_place_zone_code (zone_id, code), INDEX IDX_741D53CD9F2C3FAB (zone_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE representation (id INT AUTO_INCREMENT NOT NULL, date_heure DATETIME NOT NULL, statut VARCHAR(255) NOT NULL, evenement_id INT NOT NULL, configuration_salle_id INT NOT NULL, INDEX IDX_29D5499EFD02F13 (evenement_id), INDEX IDX_29D5499EBDD5F72E (configuration_salle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE salle (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, adresse VARCHAR(255) NOT NULL, capacite_max INT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tarif (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(30) NOT NULL, libelle VARCHAR(100) NOT NULL, description VARCHAR(255) DEFAULT NULL, roles_autorises JSON NOT NULL, quantite_min INT NOT NULL, actif TINYINT NOT NULL, UNIQUE INDEX uniq_tarif_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE tarif_representation (id INT AUTO_INCREMENT NOT NULL, prix_centimes INT NOT NULL, representation_id INT NOT NULL, zone_id INT NOT NULL, tarif_id INT NOT NULL, UNIQUE INDEX uniq_tarif_rep_zone_tarif (representation_id, zone_id, tarif_id), INDEX IDX_A4D4EE0546CE82F4 (representation_id), INDEX IDX_A4D4EE059F2C3FAB (zone_id), INDEX IDX_A4D4EE05357C0A59 (tarif_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE utilisateur (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, nom VARCHAR(100) NOT NULL, prenom VARCHAR(100) NOT NULL, telephone VARCHAR(30) DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_utilisateur_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE zone (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, capacite INT NOT NULL, est_numerotee TINYINT NOT NULL, couleur_plan VARCHAR(20) NOT NULL, configuration_id INT NOT NULL, INDEX IDX_A0EBC00773F32DD8 (configuration_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE billet ADD CONSTRAINT FK_1F034AF682EA2E54 FOREIGN KEY (commande_id) REFERENCES commande (id)');
        $this->addSql('ALTER TABLE billet ADD CONSTRAINT FK_1F034AF646CE82F4 FOREIGN KEY (representation_id) REFERENCES representation (id)');
        $this->addSql('ALTER TABLE billet ADD CONSTRAINT FK_1F034AF6DA6A219 FOREIGN KEY (place_id) REFERENCES place (id)');
        $this->addSql('ALTER TABLE billet ADD CONSTRAINT FK_1F034AF6357C0A59 FOREIGN KEY (tarif_id) REFERENCES tarif (id)');
        $this->addSql('ALTER TABLE commande ADD CONSTRAINT FK_6EEAA67D19EB6921 FOREIGN KEY (client_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE commande ADD CONSTRAINT FK_6EEAA67D858C065E FOREIGN KEY (vendeur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE configuration_salle ADD CONSTRAINT FK_D096B889DC304035 FOREIGN KEY (salle_id) REFERENCES salle (id)');
        $this->addSql('ALTER TABLE paiement ADD CONSTRAINT FK_B1DC7A1E82EA2E54 FOREIGN KEY (commande_id) REFERENCES commande (id)');
        $this->addSql('ALTER TABLE place ADD CONSTRAINT FK_741D53CD9F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE representation ADD CONSTRAINT FK_29D5499EFD02F13 FOREIGN KEY (evenement_id) REFERENCES evenement (id)');
        $this->addSql('ALTER TABLE representation ADD CONSTRAINT FK_29D5499EBDD5F72E FOREIGN KEY (configuration_salle_id) REFERENCES configuration_salle (id)');
        $this->addSql('ALTER TABLE tarif_representation ADD CONSTRAINT FK_A4D4EE0546CE82F4 FOREIGN KEY (representation_id) REFERENCES representation (id)');
        $this->addSql('ALTER TABLE tarif_representation ADD CONSTRAINT FK_A4D4EE059F2C3FAB FOREIGN KEY (zone_id) REFERENCES zone (id)');
        $this->addSql('ALTER TABLE tarif_representation ADD CONSTRAINT FK_A4D4EE05357C0A59 FOREIGN KEY (tarif_id) REFERENCES tarif (id)');
        $this->addSql('ALTER TABLE zone ADD CONSTRAINT FK_A0EBC00773F32DD8 FOREIGN KEY (configuration_id) REFERENCES configuration_salle (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE billet DROP FOREIGN KEY FK_1F034AF682EA2E54');
        $this->addSql('ALTER TABLE billet DROP FOREIGN KEY FK_1F034AF646CE82F4');
        $this->addSql('ALTER TABLE billet DROP FOREIGN KEY FK_1F034AF6DA6A219');
        $this->addSql('ALTER TABLE billet DROP FOREIGN KEY FK_1F034AF6357C0A59');
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67D19EB6921');
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67D858C065E');
        $this->addSql('ALTER TABLE configuration_salle DROP FOREIGN KEY FK_D096B889DC304035');
        $this->addSql('ALTER TABLE paiement DROP FOREIGN KEY FK_B1DC7A1E82EA2E54');
        $this->addSql('ALTER TABLE place DROP FOREIGN KEY FK_741D53CD9F2C3FAB');
        $this->addSql('ALTER TABLE representation DROP FOREIGN KEY FK_29D5499EFD02F13');
        $this->addSql('ALTER TABLE representation DROP FOREIGN KEY FK_29D5499EBDD5F72E');
        $this->addSql('ALTER TABLE tarif_representation DROP FOREIGN KEY FK_A4D4EE0546CE82F4');
        $this->addSql('ALTER TABLE tarif_representation DROP FOREIGN KEY FK_A4D4EE059F2C3FAB');
        $this->addSql('ALTER TABLE tarif_representation DROP FOREIGN KEY FK_A4D4EE05357C0A59');
        $this->addSql('ALTER TABLE zone DROP FOREIGN KEY FK_A0EBC00773F32DD8');
        $this->addSql('DROP TABLE billet');
        $this->addSql('DROP TABLE commande');
        $this->addSql('DROP TABLE configuration_salle');
        $this->addSql('DROP TABLE evenement');
        $this->addSql('DROP TABLE paiement');
        $this->addSql('DROP TABLE place');
        $this->addSql('DROP TABLE representation');
        $this->addSql('DROP TABLE salle');
        $this->addSql('DROP TABLE tarif');
        $this->addSql('DROP TABLE tarif_representation');
        $this->addSql('DROP TABLE utilisateur');
        $this->addSql('DROP TABLE zone');
    }
}
