<?php

namespace App\DataFixtures;

use App\Entity\Role;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

class RoleFixtures extends Fixture implements FixtureGroupInterface
{
    public static function getGroups(): array
    {
        return ['roles'];
    }

    public function load(ObjectManager $manager): void
    {
        $roles = [
            // Administration
            'ROLE_ADMIN' => 'Administrateur',
            'ROLE_SUPER_ADMIN' => 'Super administrateur',

            // Modules principaux
            'ROLE_HR' => 'Ressources humaines',
            'ROLE_GED' => 'Gestion électronique des documents',
            'ROLE_GAS' => 'Gestion des affaires et services',
            'ROLE_SMS' => 'SMS',
            'ROLE_RECEPTION_SERVICE' => 'Service de réception',
            'ROLE_LOGISTIC' => 'Logistique',
            'ROLE_STOCK' => 'Gestion des stocks',
            'ROLE_ASSET' => 'Immobilisations',
            'ROLE_FACILITY' => 'Bâtiments et infrastructures',
            'ROLE_FURNITURE' => 'Mobilier',
            'ROLE_FLEET' => 'Parc automobile',
            'ROLE_DOCUMENT' => 'Documents',
            'ROLE_PARTNERSHIP' => 'Partenariats',
            'ROLE_ASSOCIATION' => 'Associations',
            'ROLE_PROGRAM' => 'Programmes',
            'ROLE_THIRD_PARTY' => 'Tiers',

            // Ressources humaines
            'ROLE_HR_VIEW' => 'Consulter les ressources humaines',
            'ROLE_HR_CREATE' => 'Créer des dossiers RH',
            'ROLE_HR_EDIT' => 'Modifier les dossiers RH',
            'ROLE_HR_DELETE' => 'Supprimer les dossiers RH',
            'ROLE_HR_IMPORT' => 'Importer les données RH',
            'ROLE_HR_EXPORT' => 'Exporter les données RH',
            'ROLE_HR_APPROVE' => 'Approuver les opérations RH',
            'ROLE_HR_MANAGE' => 'Administrer les ressources humaines',
            'ROLE_HR_REPORT' => 'Consulter les rapports RH',

            // GED
            'ROLE_GED_VIEW' => 'Consulter les documents GED',
            'ROLE_GED_CREATE' => 'Créer des documents GED',
            'ROLE_GED_EDIT' => 'Modifier les documents GED',
            'ROLE_GED_DELETE' => 'Supprimer les documents GED',
            'ROLE_GED_APPROVE' => 'Approuver les documents GED',
            'ROLE_GED_POST' => 'Publier les documents GED',
            'ROLE_GED_CLOSE' => 'Clôturer les dossiers GED',
            'ROLE_GED_EXPORT' => 'Exporter les documents GED',
            'ROLE_GED_REPORT' => 'Consulter les rapports GED',

            // GAS
            'ROLE_GAS_VIEW' => 'Consulter les dossiers GAS',
            'ROLE_GAS_CREATE' => 'Créer des dossiers GAS',
            'ROLE_GAS_EDIT' => 'Modifier les dossiers GAS',
            'ROLE_GAS_DELETE' => 'Supprimer les dossiers GAS',
            'ROLE_GAS_APPROVE' => 'Approuver les opérations GAS',
            'ROLE_GAS_POST' => 'Publier les opérations GAS',
            'ROLE_GAS_CLOSE' => 'Clôturer les dossiers GAS',
            'ROLE_GAS_EXPORT' => 'Exporter les données GAS',
            'ROLE_GAS_REPORT' => 'Consulter les rapports GAS',

            // SMS
            'ROLE_SMS_VIEW' => 'Consulter le module SMS',
            'ROLE_SMS_CREATE' => 'Créer des éléments SMS',
            'ROLE_SMS_EDIT' => 'Modifier les éléments SMS',
            'ROLE_SMS_DELETE' => 'Supprimer les éléments SMS',
            'ROLE_SMS_APPROVE' => 'Approuver les opérations SMS',
            'ROLE_SMS_MANAGE' => 'Administrer le module SMS',
            'ROLE_SMS_REPORT' => 'Consulter les rapports SMS',
            'ROLE_SMS_EXPORT' => 'Exporter les données SMS',

            // Service de réception
            'ROLE_RECEPTION_SERVICE_VIEW' => 'Consulter le service de réception',
            'ROLE_RECEPTION_SERVICE_CREATE' => 'Créer des dossiers de réception',
            'ROLE_RECEPTION_SERVICE_EDIT' => 'Modifier les dossiers de réception',
            'ROLE_RECEPTION_SERVICE_DELETE' => 'Supprimer les dossiers de réception',
            'ROLE_RECEPTION_SERVICE_APPROVE' => 'Approuver les dossiers de réception',
            'ROLE_RECEPTION_SERVICE_EVALUATE' => 'Évaluer les dossiers de réception',
            'ROLE_RECEPTION_SERVICE_AWARD' => 'Attribuer les dossiers de réception',
            'ROLE_RECEPTION_SERVICE_EXPORT' => 'Exporter les données de réception',
            'ROLE_RECEPTION_SERVICE_REPORT' => 'Consulter les rapports de réception',

            // Logistique
            'ROLE_LOGISTIC_VIEW' => 'Consulter la logistique',
            'ROLE_LOGISTIC_CREATE' => 'Créer des opérations logistiques',
            'ROLE_LOGISTIC_EDIT' => 'Modifier les opérations logistiques',
            'ROLE_LOGISTIC_DELETE' => 'Supprimer les opérations logistiques',
            'ROLE_LOGISTIC_APPROVE' => 'Approuver les opérations logistiques',
            'ROLE_LOGISTIC_RECEIVE' => 'Réceptionner les livraisons',
            'ROLE_LOGISTIC_CANCEL' => 'Annuler les opérations logistiques',
            'ROLE_LOGISTIC_EXPORT' => 'Exporter les données logistiques',
            'ROLE_LOGISTIC_REPORT' => 'Consulter les rapports logistiques',

            // Stocks
            'ROLE_STOCK_VIEW' => 'Consulter les stocks',
            'ROLE_STOCK_CREATE' => 'Créer des opérations de stock',
            'ROLE_STOCK_EDIT' => 'Modifier les opérations de stock',
            'ROLE_STOCK_DELETE' => 'Supprimer les opérations de stock',
            'ROLE_STOCK_APPROVE' => 'Approuver les opérations de stock',
            'ROLE_STOCK_RECEIVE' => 'Réceptionner les stocks',
            'ROLE_STOCK_ISSUE' => 'Effectuer les sorties de stock',
            'ROLE_STOCK_TRANSFER' => 'Transférer les stocks',
            'ROLE_STOCK_INVENTORY' => 'Réaliser les inventaires de stock',
            'ROLE_STOCK_ADJUST' => 'Ajuster les quantités en stock',
            'ROLE_STOCK_EXPORT' => 'Exporter les données de stock',
            'ROLE_STOCK_REPORT' => 'Consulter les rapports de stock',

            // Immobilisations
            'ROLE_ASSET_VIEW' => 'Consulter les immobilisations',
            'ROLE_ASSET_CREATE' => 'Créer des immobilisations',
            'ROLE_ASSET_EDIT' => 'Modifier les immobilisations',
            'ROLE_ASSET_DELETE' => 'Supprimer les immobilisations',
            'ROLE_ASSET_APPROVE' => 'Approuver les opérations sur immobilisations',
            'ROLE_ASSET_ASSIGN' => 'Affecter les immobilisations',
            'ROLE_ASSET_TRANSFER' => 'Transférer les immobilisations',
            'ROLE_ASSET_DISPOSE' => 'Réformer ou céder les immobilisations',
            'ROLE_ASSET_DEPRECIATION' => 'Gérer les amortissements',
            'ROLE_ASSET_INVENTORY' => 'Inventorier les immobilisations',
            'ROLE_ASSET_EXPORT' => 'Exporter les immobilisations',
            'ROLE_ASSET_REPORT' => 'Consulter les rapports des immobilisations',

            // Bâtiments et infrastructures
            'ROLE_FACILITY_VIEW' => 'Consulter les bâtiments',
            'ROLE_FACILITY_CREATE' => 'Créer des fiches de bâtiments',
            'ROLE_FACILITY_EDIT' => 'Modifier les bâtiments',
            'ROLE_FACILITY_DELETE' => 'Supprimer les fiches de bâtiments',
            'ROLE_FACILITY_APPROVE' => 'Approuver les opérations sur bâtiments',
            'ROLE_FACILITY_MAINTENANCE' => 'Gérer la maintenance des bâtiments',
            'ROLE_FACILITY_INSPECTION' => 'Gérer les inspections des bâtiments',
            'ROLE_FACILITY_ASSIGN' => 'Gérer les affectations des locaux',
            'ROLE_FACILITY_EXPORT' => 'Exporter les données des bâtiments',
            'ROLE_FACILITY_REPORT' => 'Consulter les rapports des bâtiments',

            // Mobilier
            'ROLE_FURNITURE_VIEW' => 'Consulter le mobilier',
            'ROLE_FURNITURE_CREATE' => 'Créer des fiches de mobilier',
            'ROLE_FURNITURE_EDIT' => 'Modifier le mobilier',
            'ROLE_FURNITURE_DELETE' => 'Supprimer les fiches de mobilier',
            'ROLE_FURNITURE_APPROVE' => 'Approuver les opérations sur mobilier',
            'ROLE_FURNITURE_ASSIGN' => 'Affecter le mobilier',
            'ROLE_FURNITURE_TRANSFER' => 'Transférer le mobilier',
            'ROLE_FURNITURE_INVENTORY' => 'Inventorier le mobilier',
            'ROLE_FURNITURE_REPAIR' => 'Gérer les réparations du mobilier',
            'ROLE_FURNITURE_EXPORT' => 'Exporter les données du mobilier',
            'ROLE_FURNITURE_REPORT' => 'Consulter les rapports du mobilier',

            // Parc automobile
            'ROLE_FLEET_VIEW' => 'Consulter le parc automobile',
            'ROLE_FLEET_CREATE' => 'Créer des fiches de véhicules',
            'ROLE_FLEET_EDIT' => 'Modifier les véhicules',
            'ROLE_FLEET_DELETE' => 'Supprimer les fiches de véhicules',
            'ROLE_FLEET_APPROVE' => 'Approuver les opérations du parc automobile',
            'ROLE_FLEET_ASSIGN' => 'Affecter les véhicules',
            'ROLE_FLEET_MAINTENANCE' => 'Gérer la maintenance des véhicules',
            'ROLE_FLEET_FUEL' => 'Gérer le carburant',
            'ROLE_FLEET_TRIP' => 'Gérer les déplacements et missions',
            'ROLE_FLEET_ACCIDENT' => 'Gérer les accidents',
            'ROLE_FLEET_EXPORT' => 'Exporter les données du parc automobile',
            'ROLE_FLEET_REPORT' => 'Consulter les rapports du parc automobile',

            // Tiers
            'ROLE_THIRD_PARTY_VIEW' => 'Consulter les tiers',
            'ROLE_THIRD_PARTY_CREATE' => 'Créer des fiches de tiers',
            'ROLE_THIRD_PARTY_EDIT' => 'Modifier les fiches de tiers',
            'ROLE_THIRD_PARTY_DELETE' => 'Supprimer les fiches de tiers',
            'ROLE_THIRD_PARTY_APPROVE' => 'Approuver les dossiers des tiers',
            'ROLE_THIRD_PARTY_VALIDATE' => 'Valider les tiers',
            'ROLE_THIRD_PARTY_EXPORT' => 'Exporter les tiers',
            'ROLE_THIRD_PARTY_REPORT' => 'Consulter les rapports des tiers',
        ];

        $repository = $manager->getRepository(Role::class);

        foreach ($roles as $code => $name) {
            $role = $repository->findOneBy(['code' => $code]);

            if ($role === null) {
                $role = new Role();
                $role->setCode($code);
            }

            $role->setName($name);
            $manager->persist($role);
        }

        $manager->flush();
    }
}