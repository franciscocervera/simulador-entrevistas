# Simulador de entrevistas

Simulador web de entrevistas laborales asistidas por inteligencia artificial. **Otix**, el entrevistador virtual, guía una conversación por texto o voz, adapta las preguntas al puesto seleccionado y genera un informe de competencias en PDF a partir de las respuestas registradas.

## Características

- Seis perfiles profesionales: Técnico de Reparación, Gastronomía, Administración de Empresas, Programador, Mantenimiento y Mecatrónica.
- Ocho preguntas principales sobre experiencias y competencias del puesto, con orientación mediante el método STAR (situación, tarea, acción y resultado).
- Conversación opcional de tres preguntas en inglés, sin penalización si se omite.
- Respuestas por chat o micrófono, transcripción y reproducción de preguntas mediante OpenRouter.
- Evaluación individual de respuestas, cuatro competencias por perfil, evidencias, fortalezas, áreas de mejora y próximos pasos.
- Descarga de informe PDF generado en PHP, sin dependencias de terceros para el documento.
- Interfaz adaptable a dispositivos móviles, estado de entrevista mediante sesiones PHP y protección CSRF.

## Tecnologías

| Componente | Tecnología |
| --- | --- |
| Frontend | HTML, CSS y JavaScript nativo |
| Backend | PHP |
| Inteligencia artificial | API de OpenRouter (chat, STT y TTS) |
| Grabación | MediaRecorder y getUserMedia |
| Persistencia | Sesiones PHP; no requiere base de datos |
| Validación | PHP, Python, Node.js y GitHub Actions |

## Instalación local

### Requisitos

- PHP 8.2 o superior recomendado, con `session`, `json`, `iconv` y `openssl`.
- Extensión `curl` recomendada; alternativamente, `allow_url_fopen` habilitado para solicitudes HTTPS.
- Acceso a internet desde el servidor y una clave válida de [OpenRouter](https://openrouter.ai/keys), con acceso y saldo suficientes para los modelos seleccionados.
- Navegador compatible con MediaRecorder y permisos de micrófono para el modo de voz. La grabación requiere HTTPS o localhost.
- No se requiere Composer, npm ni base de datos para ejecutar la aplicación.

### Configuración

Clona el repositorio desde GitHub (usa la URL real de tu repositorio), entra en la carpeta del proyecto y crea el archivo de configuración:

```bash
cp .env.example .env
```

En Windows PowerShell, utiliza `Copy-Item .env.example .env`.

Edita `.env` y asigna tu propia clave a `OPENROUTER_API_KEY`.

| Variable | Valor predeterminado / propósito |
| --- | --- |
| `OPENROUTER_API_KEY` | Clave privada obligatoria |
| `OPENROUTER_CHAT_MODEL` | `openai/gpt-4.1-mini` |
| `OPENROUTER_STT_MODEL` | `openai/whisper-large-v3-turbo` |
| `OPENROUTER_TTS_MODEL` | `microsoft/mai-voice-2.1-flash` |
| `OPENROUTER_TTS_VOICE_ES` | `es-MX-Valeria:MAI-Voice-2.1-Flash` |
| `OPENROUTER_TTS_VOICE_EN` | `en-US-Olivia:MAI-Voice-2.1-Flash` |
| `OPENROUTER_TTS_VOICE` | Voz de respaldo para otros modelos compatibles |
| `APP_URL` | URL pública opcional, enviada como referencia al proveedor |
| `OPENROUTER_BASE_URL` | `https://openrouter.ai/api/v1`; configurable para pruebas locales |

Las variables de entorno del servidor tienen prioridad sobre `.env`. Si cambias un modelo de voz, configura también los identificadores de voces compatibles. Los modelos y voces corresponden a los valores del proyecto original; comprueba su disponibilidad, requisitos y tarifas en OpenRouter antes de desplegar.

### Iniciar la aplicación

Desde la raíz del repositorio:

```bash
php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8000 -t public
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000). Selecciona un puesto, elige texto o voz e inicia la entrevista. Al finalizar, podrás consultar y descargar el informe.
