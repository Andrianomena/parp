<?php

namespace App\DataFixtures;

use App\Entity\Department;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

class DepartmentFixtures extends Fixture implements FixtureGroupInterface
{
    /**
     * Permet de lancer uniquement cette fixture et ses dépendances.
     */
    public static function getGroups(): array
    {
        return ['import_employes'];
    }
    
    public function load(ObjectManager $manager): void
    {
        $departments = [
            [
                "DIRECTION DES SYSTEMES D'INFORMATION",
                "DSI", false, true,
            ],
            [
                "DIRECTION DE L’AUDIT ET DU CONTROLE INTERNE",
                "DACI", false, true,
            ],
            [
                "CABINET PPRM",
                "CAB PRRM", true, true,
            ],
            [
                "CABINET HAUT CONSEILLER DE LA REPUBLIQUE RAMPANARIVO SOLOFONIAINA THIERRY",
                "HCRT", true, true,
            ],
            [
                "CABINET DE LA REFONDATION HCRR GENERAL RABEARIMANANA LUCIEN",
                "HCRL", true, true,
            ],
            [
                "CABINET HCR ZAFITASONDRY RANOELSON MANANTENASOA MARCELLIN",
                "HCRZ", true, true,
            ],
            [
                "HAUT CONSEILLER LE COLONEL ANDRIAMIHARITSOA GERVAIS",
                "HCRG", true, true,
            ],
            [
                "CONSEIL CONSULTATIF DE LA REFONDATION DE LA REPUBLIQUE",
                "CONSEIL CONSULTATIF", true, true,
            ],
            [
                "PERSONNE RESPONSABLE DES MARCHES PUBLICS",
                "PRMP", false, true,
            ],
            [
                "DIRECTION DES RESSOURCES HUMAINES",
                "DRH", false, true,
            ],
            [
                "RESPONSABLES DES PROGRAMMES",
                "RDP", false, true,
            ],
            [
                "DIRECTION DES ETUDES JURIDIQUES",
                "DEJ", false, true,
            ],
            [
                "DIRECTION DES RELATIONS INTERNATIONALES",
                "DRI", false, true,
            ],
            [
                "SECRETARIAT GENERAL DE LA PRESIDENCE",
                "SGP", true, true,
            ],
            [
                "SECRETARIAT GENERAL ADJOINT",
                "SGAP", true, true,
            ],
            [
                "DIRECTION DES DOLEANCES",
                "DBD", false, true,
            ],
            [
                "DIRECTION ADMINISTRATIVE ET FINANCIERE",
                "DAF", false, true,
            ],
            [
                "DIRECTION DU PROTOCOLE D'ETAT",
                "DPE", false, true,
            ],
            [
                "DIRECTION DES PROJETS PRESIENTIELS POUR LA REFONDATION",
                "DPPR", false, true,
            ],
            [
                "DIRECTION UNITE PARTENARIAT PUBLIC PRIVE",
                "UPPP", false, true,
            ],
            [
                "CABINET CIVIL DU PRESIDENT",
                "DCC", true, true,
            ],
            [
                "DIRECTION DE LA COMMUNICATION",
                "DIRCOM", false, true,
            ],
            [
                "DIRECTION DE LA CELLULE ANTI CORRUPTION",
                "DCAC", false, true,
            ],
            [
                "INTENDANCE DU PALAIS D’ETAT IAVOLOHA",
                "IPEI", false, true,
            ],
            [
                "DIRECTION DU PATRIMOINE ET DE LA LOGISTIQUE",
                "DPL", false, true,
            ],
            [
                "INTENDANCE DU PALAIS D'ETAT AMBOHITSOROHITRA",
                "IPEA", false, true,
            ],
            [
                "DIRECTION DE LA SECURITE PRESIDENTIELLE/PREMIERE COMPAGNIE",
                "DSP/1er CIE", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE DE RENSEIGNEMENT",
                "DSP/SRENS", false, true,
            ],
            [
                "DIRECTION DE LA SECURITE PRESIDENTIELLE/DEUXIEME COMPAGNIE",
                "DSP/2ème CIE", false, true,
            ],
            [
                "DIRECTION DES SECURITES PRESIDENTILLES/ CABINET",
                "DSP/CAB", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE LOGISTIQUE",
                "DSP/SLOG", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE DES FORMATIONS",
                "DSP/SFORM", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE MEDICAL",
                "DSP/SMED", false, true,
            ],
            [
                "DIRECTION DE LA SÉCURITÉ PRÉSIDENTIELLE/SERVICE DES RESSOURCES HUMAINES",
                "DSP/SRH", false, true,
            ],
            [
                "DIRECTION DE LA SECURITE PRESIDENTIELLE/SERVICE INFORMATISE DE PROTECTION ET DE LIAISON",
                "DSP/SIPL", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE DES OPERATIONS",
                "DSP/OPS", false, true,
            ],
            [
                "DIRECTION SECURITE PRÉSIDENTIELLE/SERVICE FINANCIER",
                "DSP/SFIN", false, true,
            ],
            [
                // Nom légèrement différencié pour respecter name unique.
                "DIRECTION SECURITE PRESIDENTIELLE/SERVICE INFORMATISE DE PROTECTION ET DE LIAISON (GFSI)",
                "DSP/GFSI", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/ COMPAGNIE ESCORTE",
                "DSP/CIE ESCORTE", false, true,
            ],
            [
                "DIRECTION SECURITE PRESIDENTIELLE/COMPAGNIE DE SOUTIEN",
                "DSP/CIE SOUT", false, true,
            ],
            [
                "UNITE DE GOUVERNANCE DIGITALE",
                "UGD", false, true,
            ],
            [
                "SECRETARIAT PERMANENT A LA DEFENSE ET A LA SECURITE ",
                "SPDSN", false, true,
            ],
            [
                "DIRECTION DES AFFAIRES SOCIALES ",
                "DAS", false, true,
            ],
            [
                "CABINET DE LA PREMIERE DAME ",
                "CAB PRDM", false, true,
            ],
        ];

        foreach ($departments as [
            $name,
            $abbreviation,
            $strategic,
            $active,
        ]) {
            $department = new Department();

            $department
                ->setName(trim($name))
                ->setAbbreviation($abbreviation)
                ->setStrategic($strategic)
                ->setActive($active);

            $manager->persist($department);
        }

        $manager->flush();
    }
}