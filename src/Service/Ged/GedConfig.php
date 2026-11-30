<?php

namespace App\Service\Ged;

/**
 * Réglages de la GED, lus dans .env / .env.local (avec des valeurs par défaut).
 *
 *   GED_AI_ENABLED=1
 *   GED_AI_ASYNC=1
 *   GED_AI_AUTO=1
 *   GED_RESTRICT_READ=1
 *   GED_OLLAMA_URL=http://127.0.0.1:11434
 *   GED_AI_MODEL=qwen2.5:7b
 *   GED_EMBED_MODEL=bge-m3
 *   GED_AI_TIMEOUT=300
 *   GED_AI_NUM_CTX=4096
 *   GED_AI_KEEP_ALIVE=2h
 *   GED_PDFTOTEXT_PATH='C:\poppler\Library\bin\pdftotext.exe'
 *   GED_PDFTOPPM_PATH='C:\poppler\Library\bin\pdftoppm.exe'
 *   GED_TESSERACT_PATH='C:\Program Files\Tesseract-OCR\tesseract.exe'
 *   GED_OCR_LANG=fra
 *   GED_OCR_MAX_PAGES=15
 *   GED_SG_ABBREVIATION=SGP
 */
final class GedConfig
{
    private function env(string $key, string $default): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        return ($value === false || $value === null || $value === '') ? $default : (string) $value;
    }

    public function aiEnabled(): bool
    {
        return filter_var($this->env('GED_AI_ENABLED', '1'), \FILTER_VALIDATE_BOOL);
    }

    /**
     * Consultation restreinte : un utilisateur ne voit que les documents de son entité,
     * ceux dont il est l'auteur et ceux dont le circuit passe par son entité (admins : tout).
     */
    public function restrictRead(): bool
    {
        return filter_var($this->env('GED_RESTRICT_READ', '1'), \FILTER_VALIDATE_BOOL);
    }

    /**
     * Traitement IA/OCR en arrière-plan (nécessite : php bin/console messenger:consume async).
     */
    public function aiAsync(): bool
    {
        return filter_var($this->env('GED_AI_ASYNC', '1'), \FILTER_VALIDATE_BOOL);
    }

    /**
     * Analyse IA lancée automatiquement à l'enregistrement d'un document (mode arrière-plan uniquement).
     */
    /** Correction automatique par l'IA des textes OCR de mauvaise qualité (dans le worker). */
    public function aiCorrect(): bool
    {
        return filter_var($this->env('GED_AI_CORRECT', '1'), \FILTER_VALIDATE_BOOL);
    }

    public function aiAuto(): bool
    {
        return filter_var($this->env('GED_AI_AUTO', '1'), \FILTER_VALIDATE_BOOL);
    }

    public function ollamaUrl(): string
    {
        return rtrim($this->env('GED_OLLAMA_URL', 'http://127.0.0.1:11434'), '/');
    }

    public function aiModel(): string
    {
        return $this->env('GED_AI_MODEL', 'qwen2.5:7b');
    }

    public function embedModel(): string
    {
        return $this->env('GED_EMBED_MODEL', 'bge-m3');
    }

    public function aiTimeout(): int
    {
        return max(30, (int) $this->env('GED_AI_TIMEOUT', '300'));
    }

    /**
     * Taille du contexte (en jetons) demandée au modèle. Plus elle est grande, plus il faut de mémoire.
     */
    public function aiNumCtx(): int
    {
        return max(1024, min(32768, (int) $this->env('GED_AI_NUM_CTX', '4096')));
    }

    public function pdftotext(): string
    {
        return $this->env('GED_PDFTOTEXT_PATH', 'pdftotext');
    }

    public function pdftoppm(): string
    {
        return $this->env('GED_PDFTOPPM_PATH', 'pdftoppm');
    }

    public function tesseract(): string
    {
        return $this->env('GED_TESSERACT_PATH', 'tesseract');
    }

    public function ocrLang(): string
    {
        return $this->env('GED_OCR_LANG', 'fra');
    }

    public function ocrMaxPages(): int
    {
        return max(1, (int) $this->env('GED_OCR_MAX_PAGES', '15'));
    }

    /** Abréviation du département « Secrétariat Général de la Présidence » (circuit courrier). */
    public function sgAbbreviation(): string
    {
        return $this->env('GED_SG_ABBREVIATION', 'SGP');
    }

    /**
     * Durée pendant laquelle Ollama garde le modèle en mémoire après une requête (ex. 2h, 30m, -1 = toujours).
     * Évite de recharger le modèle (plusieurs secondes) à chaque question.
     */
    public function aiKeepAlive(): string|int
    {
        $value = trim($this->env('GED_AI_KEEP_ALIVE', '2h'));

        return preg_match('/^-?\d+$/', $value) ? (int) $value : $value;
    }
}
