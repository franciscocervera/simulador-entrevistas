(() => {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const csrf = document.body.dataset.csrf;
  const ui = {
    welcome: $('welcome-view'), interview: $('interview-view'), results: $('results-view'),
    welcomeForm: $('welcome-form'), welcomeMode: [...document.querySelectorAll('[data-welcome-mode]')],
    name: $('candidate-name'), role: $('job-role'), start: $('start-button'), restart: $('restart-button'),
    question: $('current-question'), kicker: $('question-kicker'), questionIndex: $('question-index'),
    stage: $('stage-description'), participant: $('participant-name'),
    progress: $('progress-fill'), stepLabel: $('step-label'), progressLabel: $('progress-label'),
    replay: $('replay-button'), history: $('chat-history'), historyCount: $('history-count'), historyPanel: document.querySelector('.history-panel'), historyToggle: $('history-toggle'),
    responseHelper: $('response-helper'), responsePanel: $('response-panel'), voiceMode: $('voice-mode'), textMode: $('text-mode'), dockText: $('dock-text-mode'),
    voiceControls: $('voice-controls'), textForm: $('text-form'), textAnswer: $('text-answer'),
    record: $('record-button'), micStatus: $('mic-status'), micHint: $('mic-hint'),
    recordingWave: $('recording-wave'), recordingTime: $('recording-time'),
    draftWrap: $('draft-wrap'), draft: $('voice-draft'), discard: $('discard-draft'),
    voiceSend: $('submit-voice'), textSend: $('submit-text'),
    evalLoading: $('evaluation-loading'), evalError: $('evaluation-error'),
    evalErrorDetail: $('evaluation-error-detail'), evalContent: $('evaluation-content'),
    evalRetry: $('retry-evaluation'), pdf: $('download-report'), toast: $('toast')
  };

  let interview = { status: 'idle' };
  let mode = 'voice';
  let busy = false;
  let microphonePending = false;
  let evaluationPending = false;
  let recorder = null;
  let microphoneStream = null;
  let recordedChunks = [];
  let recordingInterval = null;
  let recordingLimit = null;
  let recordingStartedAt = 0;
  let audioPlayer = null;
  let audioObjectUrl = null;
  let audioQuestionId = null;
  let speechSequence = 0;
  let toastTimer = null;
  const compactScreen = window.matchMedia('(max-width: 700px)');

  function make(tag, cls = '', content = '') {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    if (content !== '') el.textContent = content;
    return el;
  }

  function icon(symbol) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
    use.setAttribute('href', `#i-${symbol}`);
    svg.appendChild(use);
    return svg;
  }

  function notify(message, error = false) {
    clearTimeout(toastTimer);
    ui.toast.textContent = message;
    ui.toast.classList.toggle('error', error);
    ui.toast.classList.add('visible');
    toastTimer = setTimeout(() => ui.toast.classList.remove('visible'), 5200);
  }

  async function api(action, payload = null, as = 'json') {
    const options = { method: payload === null ? 'GET' : 'POST', credentials: 'same-origin', headers: { Accept: as === 'pdf' ? 'application/pdf' : as === 'audio' ? 'audio/mpeg' : 'application/json' } };
    if (payload !== null) {
      options.headers['X-CSRF-Token'] = csrf;
      if (payload instanceof FormData) options.body = payload;
      else {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(payload);
      }
    }
    let response;
    try { response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options); }
    catch { throw new Error('No se pudo conectar con el servidor. Verifica tu conexión.'); }
    if (!response.ok) {
      const error = await response.json().catch(() => ({}));
      throw new Error(error.error || 'El servicio no pudo procesar la solicitud.');
    }
    if (as === 'audio' || as === 'pdf') {
      const type = response.headers.get('Content-Type') || '';
      if (as === 'audio' && !type.includes('audio/')) throw new Error('La respuesta de voz no es válida.');
      if (as === 'pdf' && !type.includes('application/pdf')) throw new Error('El informe no está disponible.');
      return response.blob();
    }
    const json = await response.json();
    if (!json.ok) throw new Error(json.error || 'No se pudo completar la solicitud.');
    return json;
  }

  function show(which) {
    ui.welcome.hidden = which !== 'welcome';
    ui.interview.hidden = which !== 'interview';
    ui.results.hidden = which !== 'results';
    ui.restart.hidden = which === 'welcome';
    document.body.classList.toggle('interview-active', which === 'interview');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function updateJourney() {
    const stage = interview.status === 'finished' ? 'finished' : (interview.question?.stage || 'general');
    const order = ['general', 'technical', 'english', 'finished'];
    const position = stage === 'offer' ? 2 : order.indexOf(stage);
    document.querySelectorAll('.journey-step').forEach((el) => {
      const ix = order.indexOf(el.dataset.stage);
      el.classList.toggle('active', ix === position);
      el.classList.toggle('done', ix < position && !(ix === 2 && interview.english === 'declined'));
    });
  }

  function setMode(next) {
    if (microphonePending || (recorder && recorder.state !== 'inactive')) {
      notify('Termina primero la grabación actual.');
      return;
    }
    if (next === 'text') stopAudio();
    mode = next;
    if (mode === 'text') ui.draft.value = '';
    ui.welcomeMode.forEach((el) => {
      const selected = el.dataset.welcomeMode === mode;
      el.classList.toggle('selected', selected);
      el.setAttribute('aria-pressed', String(selected));
    });
    ui.voiceMode.classList.toggle('active', mode === 'voice');
    ui.textMode.classList.toggle('active', mode === 'text');
    ui.voiceMode.setAttribute('aria-pressed', String(mode === 'voice'));
    ui.textMode.setAttribute('aria-pressed', String(mode === 'text'));
    const hasPendingVoice = mode === 'voice' && ui.draft.value.trim().length > 0;
    ui.voiceControls.hidden = mode !== 'voice' || hasPendingVoice;
    ui.draftWrap.hidden = !hasPendingVoice;
    ui.responsePanel.hidden = mode === 'voice' && !hasPendingVoice;
    ui.textForm.hidden = mode !== 'text';
    ui.responseHelper.textContent = mode === 'voice' ? 'La transcripción se envía automáticamente.' : 'Comparte tu respuesta por escrito';
    ui.replay.hidden = mode !== 'voice';
    if (mode === 'text') resizeTextAnswer();
  }

  function setHistoryExpanded(expanded) {
    ui.historyPanel.classList.toggle('expanded', expanded);
    ui.historyToggle.setAttribute('aria-expanded', String(expanded));
    if (expanded) ui.history.scrollTop = ui.history.scrollHeight;
  }

  function resizeTextAnswer() {
    ui.textAnswer.style.height = 'auto';
    ui.textAnswer.style.height = `${Math.min(ui.textAnswer.scrollHeight, 240)}px`;
  }

  function renderHistory() {
    ui.history.replaceChildren();
    const turns = interview.turns || [];
    ui.historyCount.textContent = `${turns.length} ${turns.length === 1 ? 'respuesta' : 'respuestas'}`;
    if (!turns.length) {
      const empty = make('div', 'history-empty');
      const emptyIcon = make('div', 'history-empty-icon');
      emptyIcon.appendChild(icon('message'));
      empty.appendChild(emptyIcon, make('p', '', 'Tu conversación aparecerá aquí a medida que avances.'));
      ui.history.appendChild(empty);
      return;
    }
    turns.forEach((turn) => {
      const pair = make('div', 'history-pair');
      pair.appendChild(make('div', 'history-question', turn.question));
      pair.appendChild(make('div', 'history-answer', turn.answer));
      ui.history.appendChild(pair);
    });
    ui.history.scrollTop = ui.history.scrollHeight;
  }

  function stopAudio() {
    speechSequence += 1;
    if (audioPlayer) {
      audioPlayer.pause();
      audioPlayer.src = '';
      audioPlayer = null;
    }
    audioQuestionId = null;
    if (audioObjectUrl) {
      URL.revokeObjectURL(audioObjectUrl);
      audioObjectUrl = null;
    }
    ui.replay.disabled = false;
    const label = ui.replay.querySelector('span');
    if (label) label.textContent = 'Escuchar pregunta';
  }

  // El audio se obtiene de OpenRouter y se conserva para permitir reproducirlo con un clic posterior.
  async function speakQuestion(id, automatic = false) {
    if (!id || mode !== 'voice' || interview.status !== 'active' || microphonePending || recorder) return;
    if (audioPlayer && audioQuestionId === id) {
      // Reproducir en el mismo gesto del usuario evita bloqueos de autoplay en Firefox y Safari.
      audioPlayer.pause();
      audioPlayer.currentTime = 0;
      audioPlayer.play().then(() => {
        ui.replay.querySelector('span').textContent = 'Escuchar de nuevo';
      }).catch(() => notify('No fue posible reproducir el audio. Comprueba el volumen y los permisos del sitio.', true));
      return;
    }
    stopAudio();
    const token = speechSequence;
    ui.replay.disabled = true;
    ui.replay.querySelector('span').textContent = 'Preparando voz...';
    try {
      const blob = await api('speech', { id }, 'audio');
      if (speechSequence !== token || interview.question?.id !== id) return;
      audioObjectUrl = URL.createObjectURL(blob);
      audioPlayer = new Audio(audioObjectUrl);
      audioQuestionId = id;
      audioPlayer.onended = () => {
        ui.replay.querySelector('span').textContent = 'Escuchar de nuevo';
      };
      ui.replay.disabled = false;
      ui.replay.querySelector('span').textContent = 'Escuchar pregunta';
      try {
        await audioPlayer.play();
        ui.replay.querySelector('span').textContent = 'Escuchar de nuevo';
      } catch {
        // Una solicitud asíncrona puede perder el permiso de reproducción automática.
        if (automatic) notify('El audio está listo. Pulsa «Escuchar pregunta» para reproducirlo.');
        else notify('Pulsa nuevamente «Escuchar pregunta» para reproducir el audio preparado.');
      }
    } catch (err) {
      if (speechSequence === token) notify(`No se pudo reproducir la pregunta. ${err.message}`, true);
    } finally {
      if (speechSequence === token) {
        ui.replay.disabled = false;
        if (ui.replay.querySelector('span').textContent === 'Preparando voz...') ui.replay.querySelector('span').textContent = 'Escuchar pregunta';
      }
    }
  }

  function renderInterview(play = false) {
    show('interview');
    updateJourney();
    const q = interview.question;
    if (!q) return;
    if (audioQuestionId && audioQuestionId !== q.id) stopAudio();
    ui.participant.textContent = interview.name || 'Participante';
    ui.stage.textContent = interview.stage;
    $('interview-role').textContent = interview.role_title || 'Técnico de Reparación';
    ui.question.textContent = q.text;
    $('star-reminder').hidden = !['general', 'technical'].includes(q.stage);
    ui.kicker.textContent = q.stage === 'offer' ? 'UNA PREGUNTA ANTES DE CONTINUAR' : q.stage === 'english' ? 'LET’S SPEAK ENGLISH' : 'PREGUNTA ACTUAL';
    ui.questionIndex.textContent = String(q.index + 1).padStart(2, '0');
    const total = q.stage === 'english' ? interview.total : interview.core_total;
    const current = Math.min(total, q.index + 1);
    ui.stepLabel.textContent = `${interview.stage}`;
    ui.progressLabel.textContent = `${current} de ${total}`;
    ui.progress.style.width = `${Math.max(4, (current / total) * 100)}%`;
    renderHistory();
    ui.textAnswer.value = '';
    resizeTextAnswer();
    ui.draft.value = '';
    ui.draftWrap.hidden = true;
    setMode(mode);
    if (play && mode === 'voice') speakQuestion(q.id, true);
  }

  function renderList(id, values) {
    const root = $(id);
    root.replaceChildren();
    (values || []).forEach((item) => root.appendChild(make('li', '', item)));
    if (!(values || []).length) root.appendChild(make('li', '', id === 'result-strengths' ? 'No se identificaron fortalezas con evidencia suficiente.' : 'No se identificaron observaciones adicionales.'));
  }

  function renderEvaluation(a) {
    ui.evalLoading.hidden = true;
    ui.evalError.hidden = true;
    ui.evalContent.hidden = false;
    $('result-status-card').dataset.result = a.result;
    $('result-headline').textContent = a.headline;
    $('report-role').textContent = 'Puesto evaluado: ' + (a.role_title || interview.role_title || 'Técnico de Reparación');
    $('result-summary').textContent = a.summary;
    renderList('result-strengths', a.strengths);
    renderList('result-improvements', a.improvements);
    renderList('result-gaps', a.critical_gaps);
    renderList('result-next-steps', a.next_steps);
    const specialized = a.evidence.specialized_sufficient ?? a.evidence.technical_sufficient;
    const specializationLabel = interview.role === 'reparacion' ? 'técnicas' : 'específicas del puesto';
    $('result-coverage').textContent = `${a.evidence.sufficient} de ${a.evidence.total} respuestas; ${specialized} de 4 ${specializationLabel}.`;
    $('result-recommendation').textContent = a.recommendation;
    const reviews = $('result-answer-reviews');
    reviews.replaceChildren();
    (a.answer_reviews || []).forEach((review) => {
      const item = make('div', 'answer-review');
      const heading = make('div', 'answer-review-heading');
      heading.appendChild(make('strong', '', `Pregunta ${review.number}`), make('span', '', `${review.score} / 4`));
      item.appendChild(heading, make('p', '', review.note));
      reviews.appendChild(item);
    });
    const labels = a.competency_labels || { hardware: 'Hardware y electrónica', diagnostico: 'Diagnóstico', servidores: 'Servidores y almacenamiento', comunicacion: 'Comunicación' };
    const list = $('score-list');
    list.replaceChildren();
    Object.entries(labels).forEach(([key, label]) => {
      const entry = a.competencies?.[key];
      if (!entry) return;
      const item = make('div', 'score-item');
      const head = make('div', 'score-top');
      head.appendChild(make('strong', '', label), make('span', '', `${entry.score} / 5`));
      const bar = make('div', 'score-bar');
      const fill = make('div');
      fill.style.width = `${Math.max(0, Math.min(5, entry.score)) * 20}%`;
      bar.appendChild(fill);
      item.appendChild(head, bar, make('p', '', entry.note));
      if (entry.source_questions?.length) {
        item.appendChild(make('small', 'score-evidence', `Respaldo: ${entry.source_questions.map((n) => `pregunta ${n}`).join(', ')}`));
      }
      list.appendChild(item);
    });
    $('english-level').textContent = a.english.level;
    $('english-note').textContent = a.english.comment;
  }

  async function loadEvaluation() {
    if (evaluationPending) return;
    evaluationPending = true;
    ui.restart.disabled = true;
    ui.evalRetry.disabled = true;
    ui.evalLoading.hidden = false;
    ui.evalError.hidden = true;
    ui.evalContent.hidden = true;
    try {
      const response = await api('evaluate', {});
      interview.assessment = response.data;
      renderEvaluation(response.data);
    } catch (err) {
      ui.evalLoading.hidden = true;
      ui.evalError.hidden = false;
      ui.evalErrorDetail.textContent = err.message;
    } finally {
      evaluationPending = false;
      ui.restart.disabled = busy;
      ui.evalRetry.disabled = busy;
    }
  }

  function renderState(play = false) {
    if (interview.status === 'active') renderInterview(play);
    else if (interview.status === 'finished') {
      show('results');
      updateJourney();
      if (interview.assessment?.result && interview.assessment?.answer_reviews) renderEvaluation(interview.assessment);
      else loadEvaluation();
    } else {
      show('welcome');
      updateJourney();
    }
  }

  function setBusy(value) {
    busy = value;
    [ui.start, ui.textSend, ui.voiceSend, ui.pdf, ui.evalRetry, ui.voiceMode, ui.textMode, ui.dockText].forEach((el) => { el.disabled = value; });
    ui.record.disabled = value || microphonePending;
    ui.restart.disabled = value || microphonePending || evaluationPending;
    ui.evalRetry.disabled = value || evaluationPending;
  }

  async function start(event) {
    event.preventDefault();
    if (busy) return;
    setBusy(true);
    ui.start.textContent = 'Preparando entrevista...';
    try {
      const response = await api('start', { name: ui.name.value.trim(), role: ui.role.value });
      interview = response.data;
      renderState(true);
    } catch (err) { notify(err.message, true); }
    finally {
      setBusy(false);
      ui.start.replaceChildren('Comenzar entrevista ', icon('arrow'));
    }
  }

  async function sendAnswer(answer, method, alreadyBusy = false) {
    if ((busy && !alreadyBusy) || microphonePending || recorder || interview.status !== 'active') return false;
    if (answer.trim().length === 0) {
      notify('Escribe o graba una respuesta antes de continuar.', true);
      return false;
    }
    if (answer.length > 4500) {
      notify('La respuesta es demasiado larga.', true);
      return false;
    }
    setBusy(true);
    stopAudio();
    if (method === 'voice') {
      ui.micStatus.textContent = 'Enviando respuesta...';
      ui.micHint.textContent = 'Preparando la siguiente pregunta.';
    }
    try {
      const response = await api('answer', { answer: answer.trim(), method, id: interview.question.id });
      interview = response.data;
      renderState(true);
      return true;
    } catch (err) {
      notify(err.message, true);
      return false;
    } finally {
      setBusy(false);
      if (method === 'voice') updateMic(false);
    }
  }

  function preferredAudioType() {
    const types = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/ogg'];
    return types.find((type) => MediaRecorder.isTypeSupported(type)) || '';
  }

  function clearRecordingTimers() {
    clearInterval(recordingInterval);
    clearTimeout(recordingLimit);
    recordingInterval = null;
    recordingLimit = null;
  }

  function updateMic(recording) {
    ui.record.classList.toggle('recording', recording);
    ui.record.replaceChildren(icon(recording ? 'stop' : 'mic'));
    ui.record.setAttribute('aria-label', recording ? 'Terminar grabación' : 'Comenzar grabación');
    ui.micStatus.textContent = recording ? 'Grabando tu respuesta' : 'Listo para escuchar';
    ui.micHint.textContent = recording ? 'Pulsa de nuevo para terminar la grabación.' : 'Pulsa para hablar y vuelve a pulsar al terminar.';
    ui.recordingWave.hidden = !recording;
  }

  async function startRecording() {
    if (busy || microphonePending || recorder || interview.status !== 'active') return;
    if (!window.MediaRecorder || !navigator.mediaDevices?.getUserMedia) {
      notify('Este navegador no permite grabar audio aquí. Utiliza HTTPS o cambia al chat.', true);
      return;
    }
    microphonePending = true;
    setBusy(true);
    try {
      stopAudio();
      microphoneStream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
      const type = preferredAudioType();
      recorder = new MediaRecorder(microphoneStream, type ? { mimeType: type } : undefined);
      recordedChunks = [];
      recorder.ondataavailable = (event) => { if (event.data && event.data.size > 0) recordedChunks.push(event.data); };
      recorder.onerror = () => {
        recorder.onstop = null;
        clearRecordingTimers();
        if (recorder.state !== 'inactive') recorder.stop();
        microphoneStream?.getTracks().forEach((track) => track.stop());
        microphoneStream = null;
        recorder = null;
        recordedChunks = [];
        updateMic(false);
        setBusy(false);
        notify('La grabación se interrumpió. Inténtalo de nuevo.', true);
      };
      recorder.onstop = () => processRecording(recorder?.mimeType || type);
      recorder.start();
      recordingStartedAt = Date.now();
      ui.recordingTime.textContent = '00:00';
      updateMic(true);
      recordingInterval = setInterval(() => {
        const seconds = Math.floor((Date.now() - recordingStartedAt) / 1000);
        ui.recordingTime.textContent = `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
      }, 300);
      recordingLimit = setTimeout(() => {
        if (recorder?.state === 'recording') { stopRecording(); notify('Grabación finalizada al alcanzar el límite de 2 minutos.'); }
      }, 120000);
    } catch (err) {
      microphoneStream?.getTracks().forEach((track) => track.stop());
      microphoneStream = null;
      recorder = null;
      notify(err.name === 'NotAllowedError' ? 'Permite el acceso al micrófono en tu navegador, o usa el chat.' : 'No se pudo acceder al micrófono. Puedes responder por texto.', true);
    } finally {
      microphonePending = false;
      setBusy(false);
    }
  }

  function stopRecording() {
    if (!recorder || recorder.state !== 'recording') return;
    clearRecordingTimers();
    setBusy(true);
    recorder.stop();
    microphoneStream?.getTracks().forEach((track) => track.stop());
    microphoneStream = null;
    updateMic(false);
  }

  // La grabación se transcribe y, si es válida, se envía sin una confirmación adicional.
  async function processRecording(mimeType) {
    const blob = new Blob(recordedChunks, { type: mimeType || 'audio/webm' });
    recordedChunks = [];
    recorder = null;
    if (blob.size < 150 || blob.size > 10 * 1024 * 1024) {
      setBusy(false);
      return notify('La grabación debe tener entre 150 bytes y 10 MB.', true);
    }
    const mime = (blob.type || 'audio/webm').split(';')[0].toLowerCase();
    const format = ({ 'audio/mp4': 'mp4', 'audio/x-m4a': 'm4a', 'audio/ogg': 'ogg', 'audio/wav': 'wav', 'audio/mpeg': 'mp3', 'audio/aac': 'aac' })[mime] || 'webm';
    const form = new FormData();
    form.append('audio', blob, `respuesta.${format}`);
    form.append('format', format);
    setBusy(true);
    ui.micStatus.textContent = 'Transcribiendo respuesta...';
    ui.micHint.textContent = 'El audio se está procesando mediante OpenRouter.';
    try {
      const response = await api('transcribe', form);
      const transcript = (response.text || '').trim();
      if (!transcript) throw new Error('No se detectaron palabras. Inténtalo nuevamente.');
      if (transcript.length > 4500) throw new Error('La respuesta transcrita es demasiado larga. Graba una respuesta más breve.');
      const delivered = await sendAnswer(transcript, 'voice', true);
      if (!delivered) {
        ui.draft.value = transcript;
        setMode('voice');
        ui.draft.focus();
      }
    } catch (err) {
      notify(err.message, true);
    } finally {
      setBusy(false);
      if (interview.status === 'active' && ui.draftWrap.hidden) updateMic(false);
    }
  }

  async function downloadPdf() {
    if (busy) return;
    setBusy(true);
    const old = ui.pdf.textContent;
    ui.pdf.textContent = 'Preparando archivo...';
    try {
      const blob = await api('report', {}, 'pdf');
      const objectUrl = URL.createObjectURL(blob);
      const anchor = document.createElement('a');
      anchor.href = objectUrl;
      anchor.download = 'Informe-entrevista.pdf';
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
      setTimeout(() => URL.revokeObjectURL(objectUrl), 25000);
    } catch (err) { notify(err.message, true); }
    finally { setBusy(false); ui.pdf.replaceChildren(icon('download'), ` ${old.trim()}`); }
  }

  async function reset() {
    if (busy || microphonePending || evaluationPending) return;
    if (!window.confirm('¿Deseas terminar esta sesión? Se eliminarán las respuestas de la entrevista actual.')) return;
    stopAudio();
    if (recorder?.state === 'recording') {
      recorder.onstop = null;
      stopRecording();
      recorder = null;
      recordedChunks = [];
    }
    setBusy(true);
    try {
      const response = await api('reset', {});
      interview = response.data;
      ui.name.value = '';
      ui.draft.value = '';
      renderState();
    } catch (err) { notify(err.message, true); }
    finally { setBusy(false); }
  }

  function updateRolePreview() {
    const selected = ui.role.selectedOptions[0];
    $('welcome-role-title').textContent = selected?.dataset.title || 'Técnico de Reparación';
    $('welcome-role-subtitle').textContent = selected?.dataset.subtitle || 'Computadoras y servidores';
  }

  ui.role.addEventListener('change', updateRolePreview);
  updateRolePreview();
  ui.welcomeMode.forEach((btn) => btn.addEventListener('click', () => setMode(btn.dataset.welcomeMode)));
  ui.voiceMode.addEventListener('click', () => setMode('voice'));
  ui.textMode.addEventListener('click', () => { setMode('text'); ui.textAnswer.focus({ preventScroll: true }); });
  ui.dockText.addEventListener('click', () => { setMode('text'); if (mode === 'text') { ui.textAnswer.focus({ preventScroll: true }); ui.textAnswer.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } });
  ui.welcomeForm.addEventListener('submit', start);
  ui.replay.addEventListener('click', () => speakQuestion(interview.question?.id));
  ui.restart.addEventListener('click', reset);
  ui.record.addEventListener('click', () => {
    if (recorder?.state === 'recording') stopRecording();
    else startRecording();
  });
  ui.discard.addEventListener('click', () => { ui.draft.value = ''; setMode('voice'); });
  ui.voiceSend.addEventListener('click', async () => {
    const delivered = await sendAnswer(ui.draft.value, 'voice');
    if (delivered) ui.draft.value = '';
  });
  ui.textForm.addEventListener('submit', (event) => { event.preventDefault(); sendAnswer(ui.textAnswer.value, 'text'); });
  ui.textAnswer.addEventListener('input', resizeTextAnswer);
  ui.historyToggle.addEventListener('click', () => setHistoryExpanded(!ui.historyPanel.classList.contains('expanded')));
  compactScreen.addEventListener('change', () => setHistoryExpanded(!compactScreen.matches));
  ui.textAnswer.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !window.matchMedia('(max-width: 700px), (pointer: coarse)').matches) {
      event.preventDefault();
      ui.textForm.requestSubmit();
    }
  });
  ui.evalRetry.addEventListener('click', loadEvaluation);
  ui.pdf.addEventListener('click', downloadPdf);
  window.addEventListener('beforeunload', () => {
    microphoneStream?.getTracks().forEach((track) => track.stop());
    stopAudio();
  });

  async function init() {
    setHistoryExpanded(!compactScreen.matches);
    setMode('voice');
    setBusy(true);
    try {
      const response = await api('status');
      interview = response.data;
      renderState(false);
    } catch (err) { notify(err.message, true); }
    finally { setBusy(false); }
  }
  init();
})();
