-- Entités de la Présidence (table department)
-- Sans doublon : une entité déjà présente (même nom ou même sigle) est ignorée.
SET NAMES utf8mb4;

INSERT IGNORE INTO department (name, abbreviation, strategic, active, created_at) VALUES
('Président de la Refondation de la République', 'PRES', 1, 1, NOW()),
('HCR Général RABEARIMANANA Lucien', 'HCR-RABEARIMANANA', 1, 1, NOW()),
('HCR Général ZAFITASONDRY Ranoelson Marcellin', 'HCR-ZAFITASONDRY', 1, 1, NOW()),
('HCR Colonel RAMPANARIVO Solofoniaina Thierry', 'HCR-RAMPANARIVO', 1, 1, NOW()),
('HCR Colonel ANDRIAMIHARITSOA Gervais', 'HCR-ANDRIAMIHARITSOA', 1, 1, NOW()),
('Direction du Cabinet Civil', 'DCC', 1, 1, NOW()),
('Secrétariat Général de la Présidence', 'SGP', 1, 1, NOW()),
('Secrétariat Général Adjoint', 'SGA', 1, 1, NOW()),
('Responsable de Programme', 'RP', 0, 1, NOW()),
('Direction du Protocole d''État', 'DPE', 0, 1, NOW()),
('Direction des Systèmes d''Information', 'DSI', 0, 1, NOW()),
('Direction Administrative et Financière', 'DAF', 0, 1, NOW()),
('Direction des Ressources Humaines', 'DRH', 0, 1, NOW()),
('Direction du Patrimoine et de la Logistique', 'DPL', 0, 1, NOW()),
('Direction des Études Juridiques', 'DEJ', 0, 1, NOW()),
('Personne Responsable des Marchés Publics', 'PRMP', 0, 1, NOW()),
('Direction de la Communication', 'DCOM', 0, 1, NOW()),
('Direction des Relations Internationales', 'DRI', 0, 1, NOW()),
('Direction Cellule Anti-Corruption', 'DCAC', 0, 1, NOW()),
('Direction des Affaires Sociales', 'DAS', 0, 1, NOW()),
('Direction de l''Audit et du Contrôle Interne', 'DACI', 0, 1, NOW()),
('Direction Bureau des Doléances', 'DBD', 0, 1, NOW()),
('Direction de la Sécurité Présidentielle', 'DSP', 0, 1, NOW()),
('Direction des Projets Présidentiels de la République', 'DPPR', 0, 1, NOW()),
('Unité de Partenariat Public-Privé', 'UPPP', 0, 1, NOW()),
('Intendant du Palais d''État Iavoloha', 'IPE-IAVOLOHA', 0, 1, NOW()),
('Intendant du Palais d''État Ambohitsorohitra', 'IPE-AMBOHITSOROHITRA', 0, 1, NOW());

SELECT id, abbreviation, name FROM department ORDER BY id;
