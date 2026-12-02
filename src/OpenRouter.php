<?php
declare(strict_types=1);

final class OpenRouter
{
    private string $apiKey;
    private string $baseUrl;

    public function __construct()
    {
        $this->apiKey = envConfig('OPENROUTER_API_KEY');
        $this->baseUrl = rtrim(envConfig('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'), '/');
        if ($this->apiKey === '' || $this->apiKey === 'sk-or-v1-TU_CLAVE') {
            throw new ApiException('El servicio aún no está configurado. Añade OPENROUTER_API_KEY al archivo .env.', 503);
        }
    }

    private function request(string $path, array $data, int $timeout = 65): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: */*',
            'X-Title: Mech Robotix Entrevistas',
        ];
        $appUrl = envConfig('APP_URL');
        if (filter_var($appUrl, FILTER_VALIDATE_URL)) {
            $headers[] = 'HTTP-Referer: ' . $appUrl;
        }

        if (function_exists('curl_init')) {
            $handle = curl_init($this->baseUrl . $path);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HEADER => true,
            ]);
            $response = curl_exec($handle);
            if ($response === false) {
                $error = curl_errno($handle);
                curl_close($handle);
                error_log('OpenRouter: error de conexión cURL (' . $error . ')');
                throw new ApiException('No fue posible conectar con OpenRouter. Comprueba la conexión del servidor.', 502);
            }
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
            $rawHeaders = substr($response, 0, $headerSize);
            $body = substr($response, $headerSize);
            curl_close($handle);
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers) . "\r\n",
                    'content' => $json,
                    'timeout' => $timeout,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                ],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $body = @file_get_contents($this->baseUrl . $path, false, $context);
            if ($body === false) {
                throw new ApiException('No fue posible conectar con OpenRouter. Comprueba la conexión HTTPS del servidor.', 502);
            }
            $rawHeaders = implode("\r\n", $http_response_header ?? []);
            $status = 0;
            foreach ($http_response_header ?? [] as $line) {
                if (preg_match('/^HTTP\/\S+\s+(\d+)/', $line, $matches)) {
                    $status = (int) $matches[1];
                }
            }
        }

        if ($status < 200 || $status >= 300) {
            $reason = match ($status) {
                400 => 'La solicitud fue rechazada por OpenRouter (HTTP 400).',
                401, 403 => 'La clave de OpenRouter no es válida o no tiene acceso al modelo.',
                402 => 'La cuenta de OpenRouter no tiene créditos suficientes.',
                404 => 'El modelo seleccionado no está disponible. Revisa la configuración.',
                413 => 'El audio supera el tamaño admitido por el proveedor.',
                429 => 'Se alcanzó temporalmente el límite de solicitudes de OpenRouter.',
                default => 'OpenRouter devolvió un error HTTP ' . $status . '.',
            };
            // Mostrar el mensaje de validación del proveedor sin revelar credenciales.
            if ($status === 400 || $status === 404 || $status === 422) {
                $parsed = json_decode($body, true);
                $detail = $parsed['error']['message'] ?? $parsed['message'] ?? null;
                if (is_string($detail) && trim($detail) !== '') {
                    $detail = preg_replace('/sk-or-[A-Za-z0-9_-]+/i', '[clave protegida]', $detail);
                    $detail = preg_replace('/[\r\n\t]+/', ' ', $detail ?? '');
                    $reason .= ' ' . substr(trim(strip_tags($detail ?? '')), 0, 240);
                }
            }
            error_log(sprintf('OpenRouter %s: HTTP %d', $path, $status));
            throw new ApiException($reason, 502);
        }
        return ['body' => $body, 'headers' => $rawHeaders];
    }

    public function chat(array $messages, int $maxTokens = 280, bool $json = false): string
    {
        $request = [
            'model' => envConfig('OPENROUTER_CHAT_MODEL', 'openai/gpt-4.1-mini'),
            'messages' => $messages,
            'temperature' => $json ? 0.2 : 0.6,
            'max_tokens' => $maxTokens,
        ];
        if ($json) {
            $request['response_format'] = ['type' => 'json_object'];
        }
        $result = json_decode($this->request('/chat/completions', $request)['body'], true);
        $content = $result['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new ApiException('La IA devolvió una respuesta vacía. Inténtalo de nuevo.', 502);
        }
        return trim($content);
    }

    public function transcribe(string $bytes, string $format, string $language): string
    {
        $result = json_decode($this->request('/audio/transcriptions', [
            'model' => envConfig('OPENROUTER_STT_MODEL', 'openai/whisper-large-v3-turbo'),
            'input_audio' => ['data' => base64_encode($bytes), 'format' => $format],
            'language' => $language,
        ], 65)['body'], true);
        $transcript = $result['text'] ?? null;
        if (!is_string($transcript) || trim($transcript) === '') {
            throw new ApiException('No se detectó una respuesta clara. Intenta grabar de nuevo.', 422);
        }
        return trim($transcript);
    }

    public function speech(string $text, string $language = 'es'): string
    {
        $model = envConfig('OPENROUTER_TTS_MODEL', 'microsoft/mai-voice-2.1-flash');
        // Migrar el modelo predeterminado anterior para evitar conservar una voz sin acento mexicano.
        if ($model === 'elevenlabs/eleven-v3-conversational') {
            $model = 'microsoft/mai-voice-2.1-flash';
        }
        $isEnglish = $language === 'en';

        // Seleccionar la voz en función del idioma y de los identificadores admitidos por el modelo.
        if (str_starts_with($model, 'microsoft/mai-voice-2.1-flash')) {
            $defaultVoice = $isEnglish ? 'en-US-Olivia:MAI-Voice-2.1-Flash' : 'es-MX-Valeria:MAI-Voice-2.1-Flash';
        } elseif (str_starts_with($model, 'microsoft/mai-voice-2.1')) {
            $defaultVoice = $isEnglish ? 'en-US-Olivia:MAI-Voice-2.1' : 'es-MX-Valeria:MAI-Voice-2.1';
        } elseif (str_starts_with($model, 'elevenlabs/')) {
            $defaultVoice = 'sarah';
        } else {
            $defaultVoice = envConfig('OPENROUTER_TTS_VOICE', 'sarah');
        }
        $voice = envConfig($isEnglish ? 'OPENROUTER_TTS_VOICE_EN' : 'OPENROUTER_TTS_VOICE_ES', $defaultVoice);
        $payload = [
            'model' => $model,
            'input' => $text,
            'voice' => $voice,
            'response_format' => 'mp3',
        ];
        // Las instrucciones de estilo solo se envían a modelos que las admiten.
        if (str_starts_with($model, 'openai/gpt-4o-mini-tts')) {
            $payload['instructions'] = 'Utiliza una voz femenina, profesional y natural. En español, habla con acento mexicano neutro; en inglés, con pronunciación clara. Conserva el idioma del texto.';
        }
        $result = $this->request('/audio/speech', $payload, 65);
        $data = $result['body'];
        if (strlen($data) < 250 || str_contains(strtolower($result['headers']), 'content-type: application/json')) {
            throw new ApiException('No fue posible generar la voz. Revisa el modelo TTS configurado.', 502);
        }
        return $data;
    }
}
