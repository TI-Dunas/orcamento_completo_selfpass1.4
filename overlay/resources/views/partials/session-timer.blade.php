@php
    // Tempo total de sessao, em minutos - deve bater com SESSION_LIFETIME no .env
    $sessionTimeoutMinutes = $sessionTimeoutMinutes ?? 4;
    $sessionTimeoutMs = $sessionTimeoutMinutes * 60 * 1000;
    $warningBeforeMs = 60 * 1000; // mostra aviso 1 minuto antes de encerrar
@endphp

<div id="session-warning-banner" class="alert alert-warning text-center mb-0"
     style="display:none; position: fixed; top: 0; left: 0; right: 0; z-index: 2000; border-radius: 0;">
    ⚠️ Sua sessão vai expirar em <span id="session-warning-countdown">60</span> segundos por inatividade.
    Clique em qualquer lugar da página para continuar.
</div>

<div id="session-expired-overlay"
     style="display:none; position: fixed; inset: 0; background: rgba(13,59,38,0.95); z-index: 3000; align-items: center; justify-content: center; flex-direction: column; color: white; text-align: center; padding: 20px;">
    <h2 class="h4 mb-3">⏱️ Sessão expirada</h2>
    <p class="mb-4">
        Por segurança, sessões inativas por mais de {{ $sessionTimeoutMinutes }} minutos são
        encerradas automaticamente. Recarregue a página para continuar.
    </p>
    <button type="button" class="btn btn-success" onclick="window.location.reload()">Recarregar Página</button>
</div>

<script>
(function () {
    const SESSION_TIMEOUT_MS = {{ $sessionTimeoutMs }};
    const WARNING_BEFORE_MS = {{ $warningBeforeMs }};
    const startedAt = Date.now();

    const banner = document.getElementById('session-warning-banner');
    const countdownEl = document.getElementById('session-warning-countdown');
    const overlay = document.getElementById('session-expired-overlay');

    let warningInterval = null;

    function showWarning() {
        banner.style.display = 'block';
        let secondsLeft = Math.round(WARNING_BEFORE_MS / 1000);
        countdownEl.textContent = secondsLeft;

        warningInterval = setInterval(function () {
            secondsLeft--;
            countdownEl.textContent = Math.max(secondsLeft, 0);
            if (secondsLeft <= 0) {
                clearInterval(warningInterval);
            }
        }, 1000);
    }

    function showExpired() {
        if (warningInterval) clearInterval(warningInterval);
        banner.style.display = 'none';
        overlay.style.display = 'flex';
    }

    setTimeout(showWarning, Math.max(SESSION_TIMEOUT_MS - WARNING_BEFORE_MS, 0));
    setTimeout(showExpired, SESSION_TIMEOUT_MS);
})();
</script>
