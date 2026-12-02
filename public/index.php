<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/Interview.php';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#10253a">
  <meta name="description" content="Entrevistas por competencias adaptadas a cada puesto de trabajo, con preguntas específicas, evaluación mediante IA e informe de resultados.">
  <title>Mech Robotix | Entrevistas por competencias</title>
  <link rel="stylesheet" href="assets/css/style.css?v=8">
  <script src="assets/js/app.js?v=9" defer></script>
</head>
<body data-csrf="<?= htmlspecialchars(csrf(), ENT_QUOTES, 'UTF-8') ?>">
  <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="icon-library">
    <symbol id="i-mic" viewBox="0 0 24 24"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v5m-4 0h8"/></symbol>
    <symbol id="i-send" viewBox="0 0 24 24"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></symbol>
    <symbol id="i-volume" viewBox="0 0 24 24"><path d="M11 5 6 9H2v6h4l5 4V5Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7m3-10a9 9 0 0 1 0 13"/></symbol>
    <symbol id="i-message" viewBox="0 0 24 24"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.8-5.5a9 9 0 0 1-.8-4A8.5 8.5 0 1 1 21 11.5Z"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></symbol>
    <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
    <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M20 7v5h-5M4 17v-5h5"/><path d="M6 9a8 8 0 0 1 13.6-2M18 15A8 8 0 0 1 4.4 17"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="12" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="i-headset" viewBox="0 0 24 24"><path d="M3 13v-2a9 9 0 0 1 18 0v2M3 13h4v7H5a2 2 0 0 1-2-2v-5Zm18 0h-4v7h2a2 2 0 0 0 2-2v-5Z"/></symbol>
    <symbol id="i-cpu" viewBox="0 0 24 24"><rect x="5" y="5" width="14" height="14" rx="2"/><rect x="9" y="9" width="6" height="6" rx="1"/><path d="M9 1v4m6-4v4M9 19v4m6-4v4M19 9h4m-4 6h4M1 9h4m-4 6h4"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-play" viewBox="0 0 24 24"><path d="m8 5 11 7-11 7V5Z"/></symbol>
    <symbol id="i-stop" viewBox="0 0 24 24"><rect x="5" y="5" width="14" height="14" rx="3"/></symbol>
    <symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></symbol>
  </svg>

  <div class="app-shell">
    <aside class="sidebar" aria-label="Navegación de la entrevista">
      <div class="brand"><div class="brand-mark">MR</div><div class="brand-words"><strong>MECH ROBOTIX</strong><span>ENTREVISTAS</span></div></div>
      <div class="sidebar-divider"></div>
      <div class="nav-heading">TU RECORRIDO</div>
      <div class="journey" id="journey">
        <div class="journey-step active" data-stage="general"><div class="step-icon"><svg><use href="#i-check"/></svg></div><div><strong>Experiencias</strong><span>Competencias conductuales</span></div></div>
        <div class="journey-step" data-stage="technical"><div class="step-icon"><svg><use href="#i-cpu"/></svg></div><div><strong>Área del puesto</strong><span>Preguntas especializadas</span></div></div>
        <div class="journey-step" data-stage="english"><div class="step-icon"><svg><use href="#i-message"/></svg></div><div><strong>Inglés</strong><span>Conversación opcional</span></div></div>
        <div class="journey-step" data-stage="finished"><div class="step-icon"><svg><use href="#i-download"/></svg></div><div><strong>Resultados</strong><span>Informe de competencias</span></div></div>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <div class="topbar-brand"><div class="mini-brand-mark">MR</div><strong>MECH ROBOTIX</strong><span class="vertical-divider"></span><span>Entrevistas</span></div>
        <div class="topbar-actions"><span class="online-dot"></span><span>Entrevistador IA</span><button class="text-button" id="restart-button" type="button" hidden>Finalizar sesión</button></div>
      </header>

      <div class="view-container">
        <section id="welcome-view" class="view welcome-view" aria-labelledby="welcome-title">
          <div class="welcome-layout">
            <div class="welcome-intro">
              <div class="eyebrow"><span class="eyebrow-line"></span> MECH ROBOTIX · ENTREVISTAS</div>
              <h1 id="welcome-title">Hola, soy <span>Otix.</span><br>¿Empezamos?</h1>
              <p class="welcome-lead">Seré tu entrevistador. Hablaremos de experiencias reales, resolución de problemas y conocimientos relacionados con el puesto. Al final podrás practicar inglés si lo deseas.</p>
              <div class="welcome-side">
                <div class="preview-card">
                  <div class="preview-top"><span>TU ENTREVISTADOR</span><span class="live-indicator"><i></i> DISPONIBLE</span></div>
                  <div class="orb-scene"><div class="orb-halo"></div><div class="orb"></div><div class="orb-glow"></div></div>
                  <div class="preview-text"><strong>Estoy listo para escucharte.</strong><p>Cuéntame qué sabes hacer. Yo me encargo de guiar la conversación.</p></div>
                  <div class="preview-waves" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div>
                </div>
                <div class="tip-card"><div class="tip-icon"><svg><use href="#i-headset"/></svg></div><div><strong>¿Vas a responder por voz?</strong><p>Busca un lugar tranquilo. Tu respuesta se enviará automáticamente al terminar de hablar.</p></div></div>
              </div>
            </div>
            <div class="welcome-main-card">
              <div class="card-kicker"><svg><use href="#i-cpu"/></svg> ENTREVISTA POR COMPETENCIAS</div>
              <h2 id="welcome-role-title">Técnico de Reparación</h2>
              <p id="welcome-role-subtitle">Computadoras y servidores</p>
              <div class="meta-chips"><span><svg><use href="#i-clock"/></svg> 20–30 minutos</span><span><svg><use href="#i-message"/></svg> Inglés opcional</span><span><svg><use href="#i-download"/></svg> Informe PDF</span></div>
              <div class="star-intro" aria-label="Cómo responder con la metodología STAR">
                <strong>Responde con el método STAR</strong>
                <p>Comparte una experiencia real y explica la <b>situación</b>, tu <b>tarea</b>, las <b>acciones</b> que realizaste y el <b>resultado</b>.</p>
                <p>También puedes utilizar ejemplos de prácticas, proyectos escolares o personales.</p>
              </div>
              <div class="soft-divider"></div>
              <form id="welcome-form" autocomplete="off">
                <label class="field-label" for="job-role">Puesto a evaluar</label>
                <select id="job-role" name="role" class="name-input role-select" required>
                  <?php foreach (Interview::profiles() as $profile): ?>
                    <option value="<?= htmlspecialchars($profile['id'], ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars($profile['title'], ENT_QUOTES, 'UTF-8') ?>" data-subtitle="<?= htmlspecialchars($profile['subtitle'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($profile['title'], ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
                <span class="field-helper role-helper">Las preguntas específicas y las competencias evaluadas se adaptarán al puesto seleccionado.</span>
                <label class="field-label name-label" for="candidate-name">¿Cómo te gustaría que te llamemos?</label>
                <input id="candidate-name" class="name-input" name="candidate-name" placeholder="Tu nombre (opcional)" maxlength="65" autocomplete="given-name">
                <span class="field-helper">El nombre aparecerá en tu informe.</span>
                <div class="field-label mode-title">Elige cómo quieres responder</div>
                <div class="mode-choice" role="group" aria-label="Modalidad de entrevista">
                  <button type="button" class="mode-choice-card selected" data-welcome-mode="voice" aria-pressed="true"><svg><use href="#i-mic"/></svg><span><strong>Por voz</strong><small>Habla a tu ritmo</small></span><span class="radio-mark"></span></button>
                  <button type="button" class="mode-choice-card" data-welcome-mode="text" aria-pressed="false"><svg><use href="#i-message"/></svg><span><strong>Por texto</strong><small>Responde por chat</small></span><span class="radio-mark"></span></button>
                </div>
                <button class="primary-button start-button" id="start-button" type="submit">Comenzar entrevista <svg><use href="#i-arrow"/></svg></button>
                <p class="consent-copy">Al continuar, tus respuestas y, si usas el micrófono, tus grabaciones se enviarán a OpenRouter y sus proveedores de IA para generar preguntas, transcribir el audio y elaborar el informe. Evita compartir datos personales sensibles o información confidencial. El resultado es orientativo y requiere revisión humana.</p>
              </form>
            </div>
          </div>
        </section>

        <section id="interview-view" class="view interview-view" hidden aria-label="Entrevista activa">
          <div class="interview-header"><div><div class="eyebrow"><span class="eyebrow-line"></span> ENTREVISTA EN CURSO</div><h1>Tu entrevista <span>profesional.</span></h1><p id="stage-description">Experiencia y trayectoria</p><p class="interview-role" id="interview-role"></p></div><div class="session-id"><span>PARTICIPANTE</span><strong id="participant-name">Participante</strong></div></div>
          <div class="progress-heading"><span id="step-label">Tu progreso</span><strong id="progress-label">En curso</strong></div><div class="progress-track"><div id="progress-fill"></div></div>

          <div class="conversation-wrap">
            <div class="answer-column">
              <article class="question-panel">
                <div class="assistant-identity"><div class="assistant-avatar"><div class="avatar-core"></div></div><div><strong>Otix <span class="ai-pill">IA</span></strong><span>Tu entrevistador</span></div><span class="assistant-status"><i></i> En línea</span></div>
                <div class="question-kicker" id="question-kicker">PREGUNTA ACTUAL</div>
                <p class="current-question" id="current-question" aria-live="polite"></p>
                <p class="star-reminder" id="star-reminder"><strong>Guía STAR:</strong> situación · tarea · acción · resultado.</p>
                <button type="button" id="replay-button" class="audio-action"><svg><use href="#i-volume"/></svg> <span>Escuchar pregunta</span></button>
                <div class="question-panel-bottom"><span><svg><use href="#i-shield"/></svg> Responde a tu ritmo. La grabación de voz admite hasta 2 minutos.</span><span id="question-index">01</span></div>
              </article>

              <section id="response-panel" class="response-panel" aria-labelledby="response-title" hidden>
                <div class="response-top"><div><strong id="response-title">Tu respuesta</strong><span id="response-helper">Comparte tu respuesta por escrito</span></div><div class="mode-switch" role="group" aria-label="Cambiar modalidad"><button type="button" id="voice-mode" aria-pressed="false"><svg><use href="#i-mic"/></svg> Voz</button><button type="button" id="text-mode" class="active" aria-pressed="true"><svg><use href="#i-message"/></svg> Texto</button></div></div>
                <div id="draft-wrap" class="draft-wrap" hidden><label for="voice-draft">No se pudo enviar automáticamente. Revisa la transcripción y vuelve a intentarlo.</label><textarea id="voice-draft" rows="3" maxlength="4500" placeholder="Tu respuesta transcrita aparecerá aquí..."></textarea><div class="draft-actions"><button id="discard-draft" class="secondary-button" type="button">Volver a grabar</button><button id="submit-voice" class="primary-button small" type="button">Reintentar envío <svg><use href="#i-send"/></svg></button></div></div>
                <form id="text-form" class="text-compose" hidden><label for="text-answer" class="sr-only">Escribe tu respuesta</label><textarea id="text-answer" rows="3" maxlength="4500" aria-describedby="response-helper" placeholder="Escribe aquí tu respuesta..."></textarea><div class="text-compose-bottom"><span class="keyboard-hint">Enter para enviar · Shift + Enter para nueva línea</span><span class="mobile-hint">Puedes escribir varias líneas.</span><button class="primary-button small" id="submit-text" type="submit">Enviar respuesta <svg><use href="#i-send"/></svg></button></div></form>
              </section>
            </div>

            <aside class="history-panel" aria-label="Historial de la entrevista">
              <button type="button" id="history-toggle" class="history-toggle" aria-expanded="false" aria-controls="chat-history"><span class="history-heading"><svg><use href="#i-message"/></svg><strong>Conversación anterior</strong></span><span class="history-meta"><span id="history-count">0 respuestas</span><svg class="history-chevron"><use href="#i-chevron"/></svg></span></button>
              <div id="chat-history" class="chat-history"><div class="history-empty"><div class="history-empty-icon"><svg><use href="#i-message"/></svg></div><p>Tu conversación aparecerá aquí a medida que avances.</p></div></div>
            </aside>
          </div>

          <div id="voice-controls" class="voice-controls" role="group" aria-label="Responder por voz">
            <div class="mic-row"><button id="record-button" class="record-button" type="button" aria-label="Comenzar grabación"><svg><use href="#i-mic"/></svg></button><div class="mic-meta" role="status" aria-live="polite"><strong id="mic-status">Listo para escuchar</strong><span id="mic-hint">Pulsa para hablar y vuelve a pulsar al terminar.</span><div id="recording-wave" class="recording-wave" hidden><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><span id="recording-time">00:00</span></div></div></div>
            <button id="dock-text-mode" class="dock-text-mode" type="button"><svg><use href="#i-message"/></svg> Responder por texto</button>
          </div>
        </section>

        <section id="results-view" class="view results-view" hidden aria-labelledby="results-title">
          <div class="eyebrow"><span class="eyebrow-line"></span> ENTREVISTA COMPLETADA</div><h1 id="results-title">Resultado de tu <span>entrevista.</span></h1><p class="results-intro">Evaluación de las competencias demostradas mediante tus respuestas y sus evidencias.</p><p class="report-role" id="report-role"></p>
          <div id="evaluation-loading" class="evaluation-loading"><div class="loading-orb"></div><strong>Preparando tu evaluación</strong><p>Analizando las respuestas registradas...</p></div>
          <div id="evaluation-error" class="evaluation-error" hidden><strong>No se pudo generar la evaluación.</strong><p id="evaluation-error-detail"></p><button id="retry-evaluation" type="button" class="secondary-button">Reintentar</button></div>
          <div id="evaluation-content" hidden>
            <div class="result-headline" id="result-status-card"><div class="result-icon"><svg><use href="#i-cpu"/></svg></div><div><span>RESULTADO DE COMPETENCIAS EVALUADAS</span><h2 id="result-headline"></h2><p id="result-summary"></p></div></div>
            <div class="report-decision"><div><strong>Evidencia suficiente</strong><p id="result-coverage"></p></div><div><strong>Recomendación para reclutamiento</strong><p id="result-recommendation"></p></div></div>
            <div class="results-grid"><div class="result-section"><div class="section-heading"><span class="section-dot positive"></span><h3>Fortalezas identificadas</h3></div><ul id="result-strengths"></ul></div><div class="result-section"><div class="section-heading"><span class="section-dot improve"></span><h3>Áreas por fortalecer</h3></div><ul id="result-improvements"></ul></div></div>
            <div class="score-section"><div class="section-heading"><span class="section-dot neutral"></span><h3>Competencias evaluadas</h3></div><div id="score-list" class="score-list"></div><p>Escala de evidencia: 1 sin evidencia útil · 2 limitada · 3 básica demostrada · 4 sólida · 5 avanzada. STAR complementa la valoración, no sustituye la evidencia de competencias.</p></div>
            <div class="report-detail-grid"><div class="result-section"><div class="section-heading"><span class="section-dot improve"></span><h3>Brechas de competencias</h3></div><ul id="result-gaps"></ul></div><div class="result-section"><div class="section-heading"><span class="section-dot neutral"></span><h3>Acciones recomendadas</h3></div><ul id="result-next-steps"></ul></div></div>
            <div class="score-section"><div class="section-heading"><span class="section-dot neutral"></span><h3>Evidencia por pregunta</h3></div><div id="result-answer-reviews" class="answer-reviews"></div><p>Escala por respuesta: 0 sin información pertinente · 1 vaga · 2 parcial · 3 concreta y suficiente · 4 sólida y detallada.</p></div>
            <div class="results-bottom"><div class="english-result"><svg><use href="#i-message"/></svg><div><strong>Comunicación en inglés: <span id="english-level"></span></strong><p id="english-note"></p></div></div><button type="button" id="download-report" class="primary-button download-button"><svg><use href="#i-download"/></svg> Descargar informe PDF</button></div>
            <p class="results-disclaimer">El resultado refleja únicamente las respuestas registradas. No sustituye la validación de competencias ni la decisión humana de contratación.</p>
          </div>
        </section>
      </div>
      <footer class="app-footer"><span>Mech Robotix</span><span>© <?= date('Y') ?></span></footer>
    </main>
  </div>
  <div id="toast" class="toast" role="status" aria-live="polite"></div>
</body>
</html>
