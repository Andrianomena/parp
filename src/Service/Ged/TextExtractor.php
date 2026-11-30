<?php

namespace App\Service\Ged;

/**
 * Extraction du texte des fichiers :
 *  - PDF numériques : pdftotext (Poppler) ;
 *  - PDF scannés, ou dont la couche texte est illisible : pdftoppm (Poppler, 300 dpi) + Tesseract (OCR) ;
 *  - images : Tesseract ;
 *  - Word (.docx), OpenDocument (.odt), texte (.txt) : lecture directe en PHP.
 *
 * Le texte est ensuite nettoyé et noté (TextQuality) : entre la couche texte du PDF et l'OCR,
 * on garde le plus lisible.
 *
 * Les programmes externes sont lancés sans passer par le shell (proc_open avec tableau).
 */
final class TextExtractor
{
    private const MAX_LENGTH = 500000;

    public function __construct(private readonly GedConfig $config)
    {
    }

    /**
     * @return array{text: ?string, method: string, error: ?string, quality?: float}
     */
    public function extract(string $absolutePath): array
    {
        if (!is_file($absolutePath)) {
            return ['text' => null, 'method' => 'none', 'error' => 'Fichier introuvable.'];
        }

        $ext = strtolower(pathinfo($absolutePath, \PATHINFO_EXTENSION));

        return match (true) {
            $ext === 'pdf' => $this->fromPdf($absolutePath),
            \in_array($ext, DocumentFileStorage::IMAGES, true) => $this->fromImage($absolutePath),
            $ext === 'docx' => $this->fromZipXml($absolutePath, 'word/document.xml', 'docx'),
            $ext === 'odt' => $this->fromZipXml($absolutePath, 'content.xml', 'odt'),
            $ext === 'txt' => $this->result(file_get_contents($absolutePath) ?: null, 'txt'),
            default => ['text' => null, 'method' => 'none', 'error' => sprintf('Lecture du texte non prise en charge pour les fichiers .%s.', $ext)],
        };
    }

    /**
     * Vérifie quels outils sont disponibles (pour la page de diagnostic).
     *
     * @return array<string, array{ok: bool, detail: string}>
     */
    public function diagnose(): array
    {
        $out = [];
        foreach (['pdftotext' => [$this->config->pdftotext(), '-v'], 'pdftoppm' => [$this->config->pdftoppm(), '-v'], 'tesseract' => [$this->config->tesseract(), '--version']] as $name => $cmd) {
            $error = null;
            $output = $this->run($cmd, $error, true);
            $out[$name] = $output !== null
                ? ['ok' => true, 'detail' => trim(strtok($output, "\n") ?: $name)]
                : ['ok' => false, 'detail' => $error ?? 'introuvable'];
        }

        $error = null;
        $langs = $this->run([$this->config->tesseract(), '--list-langs'], $error, true);
        $lang = $this->config->ocrLang();
        $out['langue OCR ('.$lang.')'] = $langs !== null && preg_match('/^'.preg_quote(explode('+', $lang)[0], '/').'\r?$/m', $langs)
            ? ['ok' => true, 'detail' => 'installée']
            : ['ok' => false, 'detail' => 'langue non installée dans Tesseract'];

        return $out;
    }

    // ------------------------------------------------------------------ PDF

    /**
     * @return array{text: ?string, method: string, error: ?string}
     */
    private function fromPdf(string $path): array
    {
        $error = null;
        // Sans « -layout » : le texte suit l'ordre de lecture (paragraphes) au lieu de la mise en page en colonnes
        $raw = $this->run([$this->config->pdftotext(), '-enc', 'UTF-8', $path, '-'], $error);
        $layer = $raw !== null ? $this->result($raw, 'pdftotext') : null;

        // Couche texte présente et lisible : PDF numérique, pas besoin d'OCR
        if ($layer !== null && $layer['text'] !== null && mb_strlen($layer['text']) >= 40 && $layer['quality'] >= TextQuality::READABLE) {
            return $layer;
        }

        // Pas de texte, ou texte illisible (couche OCR ratée du scanner) : OCR par Tesseract
        $ocr = $this->ocrPdf($path);
        if ($ocr['text'] !== null && ($layer === null || $layer['text'] === null || $ocr['quality'] >= $layer['quality'])) {
            if ($layer !== null && $layer['text'] !== null) {
                $ocr['method'] = 'ocr (couche texte du PDF illisible)';
            }

            return $ocr;
        }
        if ($layer !== null && $layer['text'] !== null) {
            return $layer;
        }

        $ocr['error'] = ($error !== null ? 'pdftotext : '.$error.' — ' : '').($ocr['error'] ?? 'OCR impossible.');

        return $ocr;
    }

    /**
     * @return array{text: ?string, method: string, error: ?string}
     */
    private function ocrPdf(string $path): array
    {
        $tmp = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'ged_ocr_'.bin2hex(random_bytes(6));
        if (!@mkdir($tmp) && !is_dir($tmp)) {
            return ['text' => null, 'method' => 'ocr', 'error' => 'Impossible de créer un dossier temporaire.'];
        }

        try {
            $error = null;
            $ok = $this->run([
                // 300 dpi en niveaux de gris : la résolution recommandée pour Tesseract
                $this->config->pdftoppm(), '-r', '300', '-gray', '-png',
                '-f', '1', '-l', (string) $this->config->ocrMaxPages(),
                $path, $tmp.\DIRECTORY_SEPARATOR.'page',
            ], $error);
            if ($ok === null) {
                return ['text' => null, 'method' => 'ocr', 'error' => 'pdftoppm : '.$error];
            }

            $images = glob($tmp.\DIRECTORY_SEPARATOR.'page*.png') ?: [];
            natsort($images);

            $pages = [];
            foreach ($images as $image) {
                $pageError = null;
                $pageText = $this->tesseract($image, $pageError);
                if ($pageText === null) {
                    return ['text' => null, 'method' => 'ocr', 'error' => 'Tesseract : '.$pageError];
                }
                $pages[] = $pageText;
            }

            return $this->result(implode("\n\n", $pages), 'ocr');
        } finally {
            foreach (glob($tmp.\DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($tmp);
        }
    }

    // ------------------------------------------------------------------ Images

    /**
     * @return array{text: ?string, method: string, error: ?string}
     */
    private function fromImage(string $path): array
    {
        $error = null;
        $text = $this->tesseract($path, $error);

        return $text === null
            ? ['text' => null, 'method' => 'ocr', 'error' => 'Tesseract : '.$error]
            : $this->result($text, 'ocr');
    }

    private function tesseract(string $image, ?string &$error): ?string
    {
        // --oem 1 : moteur LSTM (le plus précis) ; --psm 3 : détection automatique des blocs de texte.
        // Si le fichier de langue installé ne contient pas le moteur LSTM, on relance avec les réglages par défaut.
        $text = $this->run([$this->config->tesseract(), $image, 'stdout', '-l', $this->config->ocrLang(), '--oem', '1', '--psm', '3'], $error);

        return $text ?? $this->run([$this->config->tesseract(), $image, 'stdout', '-l', $this->config->ocrLang()], $error);
    }

    // ------------------------------------------------------------------ Bureautique

    /**
     * @return array{text: ?string, method: string, error: ?string}
     */
    private function fromZipXml(string $path, string $entry, string $method): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['text' => null, 'method' => $method, 'error' => 'Extension PHP zip non activée (php.ini : extension=zip).'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return ['text' => null, 'method' => $method, 'error' => 'Fichier illisible.'];
        }
        $xml = $zip->getFromName($entry);
        $zip->close();

        if ($xml === false) {
            return ['text' => null, 'method' => $method, 'error' => 'Contenu introuvable dans le fichier.'];
        }

        // Fins de paragraphe et tabulations -> sauts de ligne / espaces, puis suppression des balises
        $xml = preg_replace(['#</w:p>#', '#</text:p>#', '#</text:h>#', '#<w:tab/>#', '#<w:br/>#'], ["\n", "\n", "\n", ' ', "\n"], $xml) ?? $xml;
        $text = html_entity_decode(strip_tags($xml), \ENT_QUOTES | \ENT_XML1, 'UTF-8');

        return $this->result($text, $method);
    }

    // ------------------------------------------------------------------ Outils

    /**
     * @return array{text: ?string, method: string, error: ?string, quality: float}
     */
    private function result(?string $text, string $method): array
    {
        if ($text === null) {
            return ['text' => null, 'method' => $method, 'error' => 'Aucun texte.', 'quality' => 0.0];
        }

        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $text = TextQuality::clean($text);

        if ($text === '') {
            return ['text' => null, 'method' => $method, 'error' => 'Aucun texte lisible trouvé dans le fichier.', 'quality' => 0.0];
        }

        return ['text' => mb_substr($text, 0, self::MAX_LENGTH), 'method' => $method, 'error' => null, 'quality' => TextQuality::score($text)];
    }

    /**
     * Lance un programme sans shell. Retourne la sortie standard, ou null en cas d'échec.
     *
     * @param list<string> $command
     */
    private function run(array $command, ?string &$error = null, bool $acceptAnyExitCode = false): ?string
    {
        $pipes = [];
        $process = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!\is_resource($process)) {
            $error = sprintf('programme introuvable (%s). Vérifiez le chemin dans .env.local.', $command[0]);

            return null;
        }

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        // Certains outils (pdftotext -v) écrivent leur version sur stderr
        if ($acceptAnyExitCode && ($stdout !== '' || $stderr !== '')) {
            return $stdout !== '' ? $stdout : $stderr;
        }

        if ($code !== 0) {
            $message = trim((string) $stderr);
            $error = $message !== '' ? mb_substr($message, 0, 300) : sprintf('échec (code %d) — programme introuvable ou fichier illisible.', $code);

            return null;
        }

        return (string) $stdout;
    }
}
