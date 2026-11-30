<?php

namespace App\Service\Ged;

/**
 * Client minimal de l'API Ollama (modèles d'IA exécutés localement).
 * Utilise l'extension PHP curl, aucune dépendance Composer.
 */
final class OllamaClient
{
    public function __construct(private readonly GedConfig $config)
    {
    }

    public function isAvailable(): bool
    {
        try {
            $this->request('GET', '/api/tags', null, 3);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * @return string[] noms des modèles installés
     */
    public function installedModels(): array
    {
        $data = $this->request('GET', '/api/tags', null, 5);

        return array_values(array_map(static fn (array $m) => (string) ($m['name'] ?? ''), $data['models'] ?? []));
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     */
    /**
     * @param int|null $maxTokens longueur maximale de la réponse (num_predict). Évite qu'un petit modèle
     *                            « parte en boucle » et écrive jusqu'au délai maximal.
     */
    public function chat(array $messages, bool $json = false, ?int $numCtx = null, ?int $maxTokens = null): string
    {
        $numCtx ??= $this->config->aiNumCtx();
        $options = ['temperature' => 0.2, 'num_ctx' => $numCtx];
        if ($maxTokens !== null) {
            $options['num_predict'] = $maxTokens;
            $options['repeat_penalty'] = 1.15;
        }
        $payload = [
            'model' => $this->config->aiModel(),
            'messages' => $messages,
            'stream' => false,
            'keep_alive' => $this->config->aiKeepAlive(),
            'options' => $options,
        ];
        if ($json) {
            $payload['format'] = 'json';
        }

        $data = $this->request('POST', '/api/chat', $payload, $this->config->aiTimeout());

        return trim((string) ($data['message']['content'] ?? ''));
    }

    /**
     * @return float[]
     */
    public function embed(string $text): array
    {
        $data = $this->request('POST', '/api/embed', [
            'model' => $this->config->embedModel(),
            'input' => $text,
            'keep_alive' => $this->config->aiKeepAlive(),
        ], $this->config->aiTimeout());

        $vector = $data['embeddings'][0] ?? null;
        if (!\is_array($vector) || $vector === []) {
            throw new \RuntimeException('Le modèle d\'embeddings n\'a renvoyé aucun vecteur.');
        }

        return array_map('floatval', $vector);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $payload, int $timeout): array
    {
        if (!$this->config->aiEnabled()) {
            throw new \RuntimeException('L\'IA est désactivée (GED_AI_ENABLED=0).');
        }
        if (!\function_exists('curl_init')) {
            throw new \RuntimeException('Extension PHP curl non activée (php.ini : extension=curl).');
        }

        $ch = curl_init($this->config->ollamaUrl().$path);
        curl_setopt_array($ch, [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_CONNECTTIMEOUT => 3,
            \CURLOPT_TIMEOUT => $timeout,
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        if ($payload !== null) {
            curl_setopt($ch, \CURLOPT_POSTFIELDS, json_encode($payload, \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE));
        }

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, \CURLINFO_HTTP_CODE);

        if ($body === false || $errno !== 0) {
            if ($errno === \CURLE_OPERATION_TIMEDOUT) {
                throw new \RuntimeException(sprintf(
                    'L\'IA n\'a pas répondu en %d secondes. Causes possibles : le worker est déjà en train d\'utiliser l\'IA '
                    .'(Ollama traite une seule demande à la fois : réessayez dans quelques minutes), texte trop long pour l\'ordinateur, '
                    .'ou modèle trop lourd (GED_AI_MODEL). Vous pouvez aussi augmenter GED_AI_TIMEOUT.',
                    $timeout
                ));
            }

            throw new \RuntimeException(sprintf('Ollama est injoignable à %s. Vérifiez qu\'Ollama est lancé. (%s)', $this->config->ollamaUrl(), $error));
        }

        $data = json_decode((string) $body, true);
        if ($status >= 400) {
            $message = \is_array($data) ? (string) ($data['error'] ?? '') : '';
            if (str_contains($message, 'not found')) {
                throw new \RuntimeException(sprintf('Modèle IA non installé. Lancez : ollama pull %s (détail : %s)', $path === '/api/embed' ? $this->config->embedModel() : $this->config->aiModel(), $message));
            }

            if (str_contains($message, 'terminated') || str_contains($message, 'memory') || str_contains($message, 'exit status')) {
                throw new \RuntimeException(sprintf(
                    'Le moteur IA s\'est arrêté en chargeant le modèle %s (mémoire probablement insuffisante). '
                    .'Solutions : 1) dans .env.local, mettez GED_AI_NUM_CTX=2048 ; 2) ou un modèle plus léger : GED_AI_MODEL=llama3.2:3b (déjà installé) ou qwen2.5:3b ; '
                    .'3) fermez les applications gourmandes. Détail : %s',
                    $this->config->aiModel(), $message
                ));
            }

            throw new \RuntimeException('Erreur Ollama : '.($message ?: 'HTTP '.$status));
        }

        if (!\is_array($data)) {
            throw new \RuntimeException('Réponse Ollama illisible.');
        }

        return $data;
    }
}
