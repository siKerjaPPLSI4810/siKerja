(() => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    async function requestJson(url, method = 'GET', body) {
        const headers = { Accept: 'application/json' };

        if (method !== 'GET') {
            headers['X-CSRF-TOKEN'] = csrfToken;
        }
        if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
        }

        const response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            cache: 'no-store',
            body: JSON.stringify(body),
        });

        const data = await response.json().catch(() => null);
        if (!response.ok || data === null) {
            throw { status: response.status, message: data?.message, redirectUrl: data?.redirect_url };
        }

        return data;
    }

    function errorMessage(error, conflictMessage) {
        switch (error.status) {
            case 401:
            case 419:
                return 'Login Anda sudah berakhir. Silakan masuk kembali.';
            case 403:
                return 'Halaman tes hanya tersedia untuk pencari kerja.';
            case 404:
                return 'Sesi atau soal tidak ditemukan atau tidak dapat diakses.';
            case 409:
                return conflictMessage;
            case 422:
                return 'Pilihan jawaban tidak valid. Pilih salah satu opsi A–D.';
            case 503:
                return error.message || 'Layanan tes sedang tidak tersedia. Silakan coba lagi.';
            case undefined:
                return 'Koneksi terputus. Periksa jaringan lalu coba lagi.';
            default:
                return 'Permintaan gagal diproses. Silakan coba lagi.';
        }
    }

    const start = document.querySelector('[data-test-start]');
    if (start) {
        const status = document.getElementById('test-start-status');
        start.disabled = false;
        start.addEventListener('click', async () => {
            start.disabled = true;
            status.textContent = 'Menyiapkan sesi tes…';

            try {
                const attempt = await requestJson(start.dataset.testStart, 'POST');
                const url = new URL(window.location.href);
                url.searchParams.set('attempt', attempt.id);
                window.location.assign(url);
            } catch (error) {
                status.textContent = errorMessage(error, error.message || 'Sesi tes belum dapat dimulai.');
                start.disabled = false;
            }
        });
    }

    const attempt = document.getElementById('test-attempt');
    if (!attempt) {
        return;
    }

    const get = (id) => document.getElementById(`test-${id}`);
    const status = get('status');
    const timer = get('time');
    const choices = get('choices');
    const options = get('options');
    const previous = get('previous');
    const next = get('next');
    const submit = get('submit');
    const reload = get('reload');
    const questionText = get('question-text');
    const deadline = performance.now() + Number(attempt.dataset.expiresAt) - Number(attempt.dataset.serverTime);
    const expiredMessage = 'Waktu pengerjaan tes sudah berakhir. Jawaban tidak dapat diubah.';
    let questions = [];
    let current = 0;
    let saving = false;
    let blocked = false;
    let expired = false;
    let clock;

    function updateControls() {
        choices.disabled = saving || blocked;
        previous.disabled = saving || current === 0;
        next.disabled = saving || current >= questions.length - 1;
        const lastQuestion = current === questions.length - 1;
        next.hidden = lastQuestion;
        submit.hidden = !lastQuestion;
        submit.disabled = saving || blocked;
    }

    function stopSaving(message) {
        blocked = true;
        reload.hidden = true;
        status.textContent = message;
        updateControls();
    }

    function expire() {
        expired = true;
        window.clearInterval(clock);
        timer.textContent = '00:00';
        stopSaving(expiredMessage);
    }

    function updateTimer() {
        const seconds = Math.ceil((deadline - performance.now()) / 1000);
        if (seconds <= 0) {
            expire();
            return;
        }

        const minutes = String(Math.floor(seconds / 60)).padStart(2, '0');
        timer.textContent = `${minutes}:${String(seconds % 60).padStart(2, '0')}`;
    }

    function renderQuestion() {
        const question = questions[current];
        questionText.textContent = question.question_text;
        get('category').textContent = question.category;
        get('question-number').textContent = `Soal ${current + 1} dari ${questions.length}`;

        const saved = questions.filter((item) => item.selected_option !== null).length;
        get('progress').max = questions.length;
        get('progress').value = saved;
        get('progress-text').textContent = `${saved} dari ${questions.length} jawaban tersimpan`;

        options.replaceChildren();
        for (const option of ['a', 'b', 'c', 'd']) {
            const row = document.createElement('div');
            row.className = 'form-check border rounded p-3 ps-5 mb-2';
            const input = document.createElement('input');
            input.type = 'radio';
            input.className = 'form-check-input';
            input.name = 'selected_option';
            input.id = `test-option-${option}`;
            input.value = option;
            input.checked = question.selected_option === option;
            const label = document.createElement('label');
            label.className = 'form-check-label d-block';
            label.htmlFor = input.id;
            label.textContent = `${option.toUpperCase()}. ${question.options[option]}`;
            row.append(input, label);
            options.append(row);
        }

        updateControls();
    }

    function handleFailure(error, prefix) {
        if (error.status === 409 && error.redirectUrl) {
            stopSaving(error.message);
            window.location.assign(error.redirectUrl);
        } else if (error.status === 409) {
            expire();
        } else if ([401, 403, 404, 419].includes(error.status)) {
            stopSaving(errorMessage(error));
        } else if (!blocked) {
            status.textContent = `${prefix} ${errorMessage(error)}`;
        }
    }

    async function loadQuestions() {
        if (blocked) {
            return;
        }

        reload.hidden = true;
        status.textContent = 'Memuat soal…';
        try {
            const data = await requestJson(attempt.dataset.questionsUrl);
            questions = data.questions;
            if (!blocked) {
                status.textContent = questions.length ? '' : 'Sesi ini belum memiliki soal.';
            }
            if (questions.length) {
                renderQuestion();
                get('question-card').hidden = false;
            }
        } catch (error) {
            handleFailure(error, 'Soal gagal dimuat.');
            reload.hidden = blocked;
        }
    }

    options.addEventListener('change', async (event) => {
        if (saving || blocked || !event.target.matches('input[name="selected_option"]')) {
            return;
        }
        updateTimer();
        if (expired) {
            renderQuestion();
            return;
        }

        const question = questions[current];
        saving = true;
        updateControls();
        status.textContent = 'Menyimpan jawaban…';

        try {
            const url = attempt.dataset.answerUrl.replace('QUESTION_ID', encodeURIComponent(question.id));
            const data = await requestJson(url, 'PUT', { selected_option: event.target.value });
            question.selected_option = data.selected_option;
            if (!blocked) {
                status.textContent = 'Jawaban tersimpan.';
            }
        } catch (error) {
            handleFailure(error, 'Penyimpanan jawaban belum terkonfirmasi.');
        } finally {
            saving = false;
            renderQuestion();
        }
    });

    function move(offset) {
        current += offset;
        if (!blocked) {
            status.textContent = '';
        }
        renderQuestion();
        questionText.focus();
    }

    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    submit.addEventListener('click', async () => {
        if (saving || blocked) {
            return;
        }
        if (questions.some((question) => question.selected_option === null)) {
            status.textContent = 'Lengkapi semua jawaban sebelum menyelesaikan tes.';
            return;
        }
        if (!window.confirm('Kumpulkan semua jawaban? Setelah dikumpulkan, jawaban tidak dapat diubah.')) {
            return;
        }

        updateTimer();
        if (expired) {
            return;
        }

        saving = true;
        updateControls();
        status.textContent = 'Mengumpulkan jawaban…';

        try {
            const data = await requestJson(attempt.dataset.submitUrl, 'POST');
            window.clearInterval(clock);
            stopSaving(data.message);
            window.location.assign(data.redirect_url);
        } catch (error) {
            if (error.status === 422 && !blocked) {
                status.textContent = error.message || 'Lengkapi semua jawaban sebelum menyelesaikan tes.';
            } else {
                handleFailure(error, 'Pengumpulan jawaban belum terkonfirmasi.');
            }
        } finally {
            saving = false;
            updateControls();
        }
    });
    reload.addEventListener('click', loadQuestions);

    clock = window.setInterval(updateTimer, 250);
    updateTimer();
    loadQuestions();
})();
