/**
 * STEP MASTER - Interactive Exam & Practice Runner Engine
 * Handles timer, question rendering, navigator, auto-save via PDO backend,
 * mark for review, Practice feedback, confirmation modal, and auto-submit.
 */

document.addEventListener('DOMContentLoaded', () => {
    const cfg = window.EXAM_CONFIG;
    if (!cfg || !Array.isArray(cfg.questions) || cfg.questions.length === 0) return;

    const questions = cfg.questions;
    let currentIndex = 0;
    let isSubmitting = false;

    // Track practice feedback revealed locally in memory during practice session
    const practiceFeedbackCache = {};

    // DOM Elements
    const passageCol = document.getElementById('passageColumn');
    const questionCol = document.getElementById('questionColumn');
    const navigatorCol = document.getElementById('navigatorColumn');

    const passageCategoryBadge = document.getElementById('passageCategoryBadge');
    const passageTitle = document.getElementById('passageTitle');
    const passageBody = document.getElementById('passageBody');
    const passageTtsBar = document.getElementById('passageTtsBar');
    const passageTtsPlayBtn = document.getElementById('passageTtsPlayBtn');
    const passageTtsStopBtn = document.getElementById('passageTtsStopBtn');
    const passageTtsRate = document.getElementById('passageTtsRate');
    const togglePassageTranscriptBtn = document.getElementById('togglePassageTranscriptBtn');

    const qNumberBadge = document.getElementById('qNumberBadge');
    const qCategoryBadge = document.getElementById('qCategoryBadge');
    const qSkillBadge = document.getElementById('qSkillBadge');
    const markReviewBtn = document.getElementById('markReviewBtn');

    const shortTranscriptWrapper = document.getElementById('shortTranscriptWrapper');
    const shortTranscriptBox = document.getElementById('shortTranscriptBox');
    const shortTtsPlayBtn = document.getElementById('shortTtsPlayBtn');
    const shortTtsStopBtn = document.getElementById('shortTtsStopBtn');
    const shortTtsRate = document.getElementById('shortTtsRate');
    const toggleShortTranscriptBtn = document.getElementById('toggleShortTranscriptBtn');

    const errorIdHint = document.getElementById('errorIdHint');
    const questionStem = document.getElementById('questionStem');
    const optionsContainer = document.getElementById('optionsContainer');
    const clearOptionBtn = document.getElementById('clearOptionBtn');
    const saveStatusText = document.getElementById('saveStatusText');

    const checkPracticeAnswerBtn = document.getElementById('checkPracticeAnswerBtn');
    const practiceFeedbackBox = document.getElementById('practiceFeedbackBox');

    const prevBtn = document.getElementById('prevQuestionBtn');
    const nextBtn = document.getElementById('nextQuestionBtn');
    const progressOrderLabel = document.getElementById('progressOrderLabel');

    const navGrid = document.getElementById('questionNavigatorGrid');
    const navSummaryBadge = document.getElementById('navSummaryBadge');
    const headerAnsweredCount = document.getElementById('headerAnsweredCount');

    const timerBox = document.getElementById('examTimerBox');
    const timerDisplay = document.getElementById('examTimerDisplay');

    const submitModalEl = document.getElementById('submitConfirmModal');
    const submitModal = submitModalEl ? new bootstrap.Modal(submitModalEl) : null;
    const openSubmitModalBtn = document.getElementById('openSubmitModalBtn');
    const navSubmitBtn = document.getElementById('navSubmitBtn');
    const finalSubmitForm = document.getElementById('finalSubmitForm');

    let transcriptHiddenInPractice = false;

    function formatTime(sec) {
        sec = Math.max(0, Math.floor(sec));
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        return [h, m, s].map(v => String(v).padStart(2, '0')).join(':');
    }

    // =========================================================================
    // TIMER (Countdown for Simulation, Elapsed Stopwatch for Practice)
    // =========================================================================
    let remaining = cfg.remaining_seconds;
    let elapsed = cfg.elapsed_seconds;

    function updateTimerUI() {
        if (cfg.exam_mode === 'simulation' && cfg.time_limit > 0) {
            timerDisplay.textContent = formatTime(remaining);
            timerBox.classList.remove('timer-warning', 'timer-danger');
            if (remaining <= 300) {
                timerBox.classList.add('timer-danger');
            } else if (remaining <= 900) {
                timerBox.classList.add('timer-warning');
            }
        } else {
            timerDisplay.textContent = formatTime(elapsed);
        }
    }

    updateTimerUI();
    const timerInterval = setInterval(() => {
        if (isSubmitting) return;
        if (cfg.exam_mode === 'simulation' && cfg.time_limit > 0) {
            remaining--;
            updateTimerUI();
            if (remaining <= 0) {
                clearInterval(timerInterval);
                autoSubmitExam();
            }
        } else {
            elapsed++;
            updateTimerUI();
        }
    }, 1000);

    async function autoSubmitExam() {
        if (isSubmitting) return;
        isSubmitting = true;
        if (window.StepTTS) window.StepTTS.stop();
        try {
            const res = await fetch(cfg.submit_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': cfg.csrf_token,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    session_id: cfg.session_id,
                    csrf_token: cfg.csrf_token
                })
            });
            const data = await res.json();
            if (data && data.redirect_url) {
                window.location.href = data.redirect_url;
                return;
            }
        } catch (err) {
            console.error('Auto-submit error:', err);
        }
        if (finalSubmitForm) finalSubmitForm.submit();
    }

    // =========================================================================
    // NAVIGATOR BUILDER
    // =========================================================================
    function buildNavigator() {
        navGrid.innerHTML = '';

        if (cfg.exam_mode === 'simulation') {
            const groups = [
                { label: 'Section I: Listening (1–30)', catId: 1 },
                { label: 'Section II: Structure (31–60)', catId: 2 },
                { label: 'Section III: Reading (61–90)', catId: 3 }
            ];
            groups.forEach(g => {
                const indices = [];
                questions.forEach((q, idx) => {
                    if (q.category_id === g.catId) indices.push(idx);
                });
                if (indices.length === 0) return;

                const hdr = document.createElement('div');
                hdr.className = 'small fw-bold text-navy mt-2 mb-1';
                hdr.textContent = g.label;
                navGrid.appendChild(hdr);

                const grid = document.createElement('div');
                grid.className = 'q-nav-grid mb-2';
                indices.forEach(idx => grid.appendChild(createNavBtn(idx)));
                navGrid.appendChild(grid);
            });
        } else {
            const grid = document.createElement('div');
            grid.className = 'q-nav-grid';
            questions.forEach((q, idx) => grid.appendChild(createNavBtn(idx)));
            navGrid.appendChild(grid);
        }
    }

    function createNavBtn(idx) {
        const q = questions[idx];
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'q-nav-btn';
        btn.dataset.index = idx;
        btn.textContent = q.question_number;
        const dot = document.createElement('span');
        dot.className = 'mark-dot';
        btn.appendChild(dot);
        btn.addEventListener('click', () => {
            currentIndex = idx;
            renderCurrentQuestion();
        });
        return btn;
    }

    function updateNavigatorStates() {
        let answered = 0;
        let marked = 0;
        questions.forEach((q, idx) => {
            if (q.selected_option) answered++;
            if (q.is_marked) marked++;
            const btn = navGrid.querySelector(`.q-nav-btn[data-index="${idx}"]`);
            if (!btn) return;
            btn.classList.toggle('answered', Boolean(q.selected_option));
            btn.classList.toggle('marked', Boolean(q.is_marked));
            btn.classList.toggle('current', idx === currentIndex);
        });
        if (headerAnsweredCount) headerAnsweredCount.textContent = answered;
        if (navSummaryBadge) navSummaryBadge.textContent = `${answered}/${questions.length} Dijawab`;
        return { answered, marked, unanswered: questions.length - answered };
    }

    // =========================================================================
    // RENDER QUESTION
    // =========================================================================
    function resetTtsButtons() {
        if (shortTtsPlayBtn) shortTtsPlayBtn.classList.remove('d-none');
        if (shortTtsStopBtn) shortTtsStopBtn.classList.add('d-none');
        if (passageTtsPlayBtn) passageTtsPlayBtn.classList.remove('d-none');
        if (passageTtsStopBtn) passageTtsStopBtn.classList.add('d-none');
    }

    function renderCurrentQuestion() {
        if (window.StepTTS) window.StepTTS.stop();
        resetTtsButtons();

        const q = questions[currentIndex];
        const hasPassage = Boolean(q.passage_id && q.passage_html);

        // Layout columns: 3-col split when passage exists, 2-col otherwise
        if (hasPassage) {
            passageCol.classList.remove('d-none');
            questionCol.className = 'col-lg-4';
            navigatorCol.className = 'col-lg-3';

            passageCategoryBadge.textContent = q.category_id === 1 ? 'Listening Script' : 'Reading Passage';
            passageTitle.textContent = q.passage_title || 'Passage';
            passageBody.innerHTML = q.passage_html;

            if (q.category_id === 1) {
                passageTtsBar.classList.remove('d-none');
                if (cfg.exam_mode !== 'simulation') {
                    togglePassageTranscriptBtn.classList.remove('d-none');
                    passageBody.classList.toggle('d-none', transcriptHiddenInPractice);
                    togglePassageTranscriptBtn.innerHTML = transcriptHiddenInPractice
                        ? '<i class="bi bi-eye me-1"></i>Tampilkan Skrip'
                        : '<i class="bi bi-eye-slash me-1"></i>Sembunyikan Skrip';
                } else {
                    togglePassageTranscriptBtn.classList.add('d-none');
                    passageBody.classList.remove('d-none');
                }
            } else {
                passageTtsBar.classList.add('d-none');
                togglePassageTranscriptBtn.classList.add('d-none');
                passageBody.classList.remove('d-none');
            }
        } else {
            passageCol.classList.add('d-none');
            questionCol.className = 'col-lg-8';
            navigatorCol.className = 'col-lg-4';
        }

        // Question badges
        qNumberBadge.textContent = `Soal #${q.question_number}`;
        qCategoryBadge.textContent = q.category_name;
        qSkillBadge.textContent = q.skill;

        // Mark button state
        updateMarkButton(q.is_marked);

        // Short Listening Part A transcript (when not in passage pane)
        if (!hasPassage && q.category_id === 1 && q.transcript_html) {
            shortTranscriptWrapper.classList.remove('d-none');
            shortTranscriptBox.innerHTML = q.transcript_html;
            if (cfg.exam_mode !== 'simulation') {
                toggleShortTranscriptBtn.classList.remove('d-none');
                shortTranscriptBox.classList.toggle('d-none', transcriptHiddenInPractice);
                toggleShortTranscriptBtn.innerHTML = transcriptHiddenInPractice
                    ? '<i class="bi bi-eye me-1"></i>Tampilkan Transkrip'
                    : '<i class="bi bi-eye-slash me-1"></i>Sembunyikan Transkrip';
            } else {
                toggleShortTranscriptBtn.classList.add('d-none');
                shortTranscriptBox.classList.remove('d-none');
            }
        } else {
            shortTranscriptWrapper.classList.add('d-none');
        }

        // Error identification hint
        errorIdHint.classList.toggle('d-none', q.question_type !== 'error_identification');

        // Stem
        questionStem.innerHTML = q.question_html;

        // Options
        optionsContainer.innerHTML = '';
        const fb = practiceFeedbackCache[q.question_id] || null;
        q.options.forEach(opt => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'option-item';
            if (q.selected_option === opt.option_label) {
                btn.classList.add('selected');
            }
            if (fb) {
                if (opt.option_label === fb.correct_option) {
                    btn.classList.add('option-correct');
                } else if (q.selected_option === opt.option_label && !fb.is_correct) {
                    btn.classList.add('option-wrong');
                }
            }

            const badge = document.createElement('span');
            badge.className = 'option-badge';
            badge.textContent = opt.option_label;

            const txt = document.createElement('span');
            txt.className = 'pt-1';
            txt.textContent = opt.option_text;

            btn.appendChild(badge);
            btn.appendChild(txt);
            btn.addEventListener('click', () => selectOption(opt.option_label));
            optionsContainer.appendChild(btn);
        });

        clearOptionBtn.classList.toggle('d-none', !q.selected_option);
        saveStatusText.textContent = '';

        // Practice mode feedback box
        if (practiceFeedbackBox) {
            if (fb) {
                renderPracticeFeedback(fb);
            } else {
                practiceFeedbackBox.classList.add('d-none');
                practiceFeedbackBox.innerHTML = '';
            }
        }

        // Prev / Next state
        prevBtn.disabled = currentIndex === 0;
        nextBtn.disabled = currentIndex === questions.length - 1;
        progressOrderLabel.textContent = `Urutan ${currentIndex + 1} dari ${questions.length} soal`;

        updateNavigatorStates();
    }

    function updateMarkButton(isMarked) {
        if (isMarked) {
            markReviewBtn.classList.remove('btn-outline-warning', 'text-dark');
            markReviewBtn.classList.add('btn-accent');
            markReviewBtn.innerHTML = '<i class="bi bi-bookmark-fill me-1"></i><span>Ditandai Review</span>';
        } else {
            markReviewBtn.classList.add('btn-outline-warning', 'text-dark');
            markReviewBtn.classList.remove('btn-accent');
            markReviewBtn.innerHTML = '<i class="bi bi-bookmark me-1"></i><span>Mark for Review</span>';
        }
    }

    function renderPracticeFeedback(fb) {
        if (!practiceFeedbackBox) return;
        practiceFeedbackBox.classList.remove('d-none');
        const statusAlert = fb.is_correct
            ? '<div class="alert alert-success py-2 px-3 small fw-semibold mb-2"><i class="bi bi-check-circle-fill me-1"></i>Jawaban Anda Benar! (Kunci: ' + escapeHtml(fb.correct_option) + ')</div>'
            : '<div class="alert alert-danger py-2 px-3 small fw-semibold mb-2"><i class="bi bi-x-circle-fill me-1"></i>Jawaban Belum Tepat. Kunci Jawaban: ' + escapeHtml(fb.correct_option) + '</div>';
        practiceFeedbackBox.innerHTML = statusAlert +
            '<div class="explanation-box small">' +
            '<div class="fw-bold mb-1"><i class="bi bi-journal-text me-1"></i>Pembahasan Akademis (' + escapeHtml(fb.skill) + '):</div>' +
            '<div>' + escapeHtml(fb.explanation) + '</div>' +
            '</div>';
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str ?? '';
        return div.innerHTML;
    }

    // =========================================================================
    // PERSIST ANSWER & MARK VIA FETCH
    // =========================================================================
    async function persistQuestionState(payload) {
        saveStatusText.textContent = 'Menyimpan...';
        try {
            const res = await fetch(cfg.save_url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': cfg.csrf_token
                },
                body: JSON.stringify({
                    session_id: cfg.session_id,
                    csrf_token: cfg.csrf_token,
                    ...payload
                })
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                saveStatusText.textContent = data.error || 'Gagal menyimpan';
                return null;
            }
            saveStatusText.textContent = 'Tersimpan';
            return data;
        } catch (err) {
            console.error(err);
            saveStatusText.textContent = 'Koneksi terganggu';
            return null;
        }
    }

    async function selectOption(label) {
        const q = questions[currentIndex];
        q.selected_option = label;
        delete practiceFeedbackCache[q.question_id];
        renderCurrentQuestion();
        await persistQuestionState({
            question_id: q.question_id,
            selected_option: label
        });
    }

    if (clearOptionBtn) {
        clearOptionBtn.addEventListener('click', async () => {
            const q = questions[currentIndex];
            q.selected_option = null;
            delete practiceFeedbackCache[q.question_id];
            renderCurrentQuestion();
            await persistQuestionState({
                question_id: q.question_id,
                selected_option: null
            });
        });
    }

    markReviewBtn.addEventListener('click', async () => {
        const q = questions[currentIndex];
        q.is_marked = !q.is_marked;
        updateMarkButton(q.is_marked);
        updateNavigatorStates();
        await persistQuestionState({
            question_id: q.question_id,
            is_marked: q.is_marked ? 1 : 0
        });
    });

    if (checkPracticeAnswerBtn) {
        checkPracticeAnswerBtn.addEventListener('click', async () => {
            const q = questions[currentIndex];
            if (!q.selected_option) {
                alert('Pilih salah satu jawaban (A, B, C, atau D) terlebih dahulu.');
                return;
            }
            const data = await persistQuestionState({
                question_id: q.question_id,
                selected_option: q.selected_option,
                reveal_explanation: true
            });
            if (data && data.practice_feedback) {
                practiceFeedbackCache[q.question_id] = data.practice_feedback;
                renderCurrentQuestion();
            }
        });
    }

    // Navigation buttons
    prevBtn.addEventListener('click', () => {
        if (currentIndex > 0) {
            currentIndex--;
            renderCurrentQuestion();
        }
    });

    nextBtn.addEventListener('click', () => {
        if (currentIndex < questions.length - 1) {
            currentIndex++;
            renderCurrentQuestion();
        }
    });

    // Transcript visibility toggle (Practice Mode only)
    function togglePracticeTranscript() {
        transcriptHiddenInPractice = !transcriptHiddenInPractice;
        renderCurrentQuestion();
    }
    if (toggleShortTranscriptBtn) toggleShortTranscriptBtn.addEventListener('click', togglePracticeTranscript);
    if (togglePassageTranscriptBtn) togglePassageTranscriptBtn.addEventListener('click', togglePracticeTranscript);

    // =========================================================================
    // TTS AUDIO CONTROLS
    // =========================================================================
    if (shortTtsPlayBtn) {
        shortTtsPlayBtn.addEventListener('click', () => {
            const q = questions[currentIndex];
            window.StepTTS.play(q.transcript_raw, {
                rate: parseFloat(shortTtsRate.value || '1'),
                transcriptContainer: shortTranscriptBox,
                onStatusChange: status => {
                    const playing = status === 'playing';
                    shortTtsPlayBtn.classList.toggle('d-none', playing);
                    shortTtsStopBtn.classList.toggle('d-none', !playing);
                }
            });
        });
    }
    if (shortTtsStopBtn) {
        shortTtsStopBtn.addEventListener('click', () => window.StepTTS.stop());
    }

    if (passageTtsPlayBtn) {
        passageTtsPlayBtn.addEventListener('click', () => {
            const q = questions[currentIndex];
            window.StepTTS.play(q.passage_raw || q.transcript_raw, {
                rate: parseFloat(passageTtsRate.value || '1'),
                transcriptContainer: passageBody,
                onStatusChange: status => {
                    const playing = status === 'playing';
                    passageTtsPlayBtn.classList.toggle('d-none', playing);
                    passageTtsStopBtn.classList.toggle('d-none', !playing);
                }
            });
        });
    }
    if (passageTtsStopBtn) {
        passageTtsStopBtn.addEventListener('click', () => window.StepTTS.stop());
    }

    // =========================================================================
    // SUBMIT MODAL
    // =========================================================================
    function openSubmitConfirmation() {
        const stats = updateNavigatorStates();
        document.getElementById('modalAnsweredCount').textContent = stats.answered;
        document.getElementById('modalUnansweredCount').textContent = stats.unanswered;
        document.getElementById('modalMarkedCount').textContent = stats.marked;
        if (submitModal) submitModal.show();
    }

    if (openSubmitModalBtn) openSubmitModalBtn.addEventListener('click', openSubmitConfirmation);
    if (navSubmitBtn) navSubmitBtn.addEventListener('click', openSubmitConfirmation);
    if (finalSubmitForm) {
        finalSubmitForm.addEventListener('submit', () => {
            isSubmitting = true;
            if (window.StepTTS) window.StepTTS.stop();
        });
    }

    // Initial render
    buildNavigator();
    renderCurrentQuestion();
});
