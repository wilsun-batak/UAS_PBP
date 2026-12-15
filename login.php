<?php
require_once __DIR__ . '/includes/session.php';
send_no_cache_headers();
redirect_if_logged_in();

$flashMessage = get_flash_message();
$oldInput = get_old_input();
$requestedMode = $_GET['mode'] ?? ($initialAuthMode ?? 'login');
$authMode = ($requestedMode === 'register') ? 'register' : 'login';
$oldCurrency = $oldInput['reg_currency'] ?? 'IDR';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $authMode === 'register' ? 'Daftar Kreator' : 'Masuk Kreator' ?> — Saweria Portal</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="saweria-auth-body">
<script>
(function () {
    try {
        if (localStorage.getItem('sapakreator_theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    } catch (e) {}
})();
</script>

<button type="button" id="themeToggleBtn" class="theme-toggle-btn auth-theme-toggle" aria-label="Ganti tema terang atau gelap" title="Ganti Tema (Terang / Gelap)">
    <svg class="theme-icon-sun" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="5"/>
        <line x1="12" y1="1" x2="12" y2="3"/>
        <line x1="12" y1="21" x2="12" y2="23"/>
        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
        <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
        <line x1="1" y1="12" x2="3" y2="12"/>
        <line x1="21" y1="12" x2="23" y2="12"/>
        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
        <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
    </svg>
    <svg class="theme-icon-moon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
    </svg>
    <span class="theme-toggle-label">Gelap</span>
</button>

<main class="auth-wrapper">
    <section class="showcase-card" aria-label="Autentikasi Kreator Saweria">
        <!-- Midnight Navy & Gold Logo Hero Crest -->
        <div class="logo-hero">
            <img src="assets/logo-saweria.jpg?v=3" alt="Saweria — Dukung Kreator Favoritmu!">
        </div>

        <div class="card-body">
            <?php if ($flashMessage !== ''): ?>
                <div class="flash-banner" role="status">
                    <span class="flash-dot" aria-hidden="true"></span>
                    <span><?= h($flashMessage) ?></span>
                </div>
            <?php endif; ?>

            <!-- PANEL 1: LOGIN -->
            <div id="panelLogin" class="auth-panel <?= $authMode === 'login' ? 'active' : '' ?>">
                <h1 class="panel-title">Masuk ke Portal Kreator</h1>
                <p class="panel-desc">Kelola Mabar, Overlay stream, KirimKirim, Wishlist, dan dukungan masuk dalam satu tempat.</p>

                <form method="post" action="login.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="login">

                    <div class="field-group">
                        <label for="loginEmail" class="field-label">Email</label>
                        <div class="input-shell">
                            <span class="input-icon" aria-hidden="true">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                                    <polyline points="22,6 12,13 2,6"/>
                                </svg>
                            </span>
                            <input
                                id="loginEmail"
                                name="email"
                                type="email"
                                class="form-control has-left-icon"
                                value="<?= h($oldInput['login_email'] ?? '') ?>"
                                placeholder="nama@email.com"
                                autocomplete="email"
                                required
                            >
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="loginPassword" class="field-label">Kata Sandi</label>
                        <div class="input-shell">
                            <span class="input-icon" aria-hidden="true">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                </svg>
                            </span>
                            <input
                                id="loginPassword"
                                name="password"
                                type="password"
                                class="form-control has-left-icon has-right-btn"
                                placeholder="Masukkan kata sandi"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="toggle-pass-btn"
                                aria-label="Tampilkan atau sembunyikan kata sandi"
                                onclick="togglePassword('loginPassword', this)"
                            >
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="login-meta-row">
                        <label class="check-label">
                            <input type="checkbox" name="remember_me" checked>
                            <span>Ingat saya</span>
                        </label>
                        <button type="button" class="link-btn" onclick="switchAuthMode('register')">Belum punya akun?</button>
                    </div>

                    <button type="submit" class="btn-navy-primary">Masuk ke Dashboard</button>
                </form>
            </div>

            <!-- PANEL 2: REGISTER -->
            <div id="panelRegister" class="auth-panel <?= $authMode === 'register' ? 'active' : '' ?>">
                <h1 class="panel-title">Daftar Kreator Baru</h1>
                <p class="panel-desc">Buat halaman dukungan Saweria milikmu sendiri dan mulai terima dukungan dari penonton.</p>

                <form method="post" action="login.php" id="registerForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="register">

                    <div class="field-row">
                        <div class="field-group">
                            <label for="regFullName" class="field-label">Nama Tampilan</label>
                            <input
                                id="regFullName"
                                name="full_name"
                                type="text"
                                class="form-control"
                                placeholder="Contoh: Afrian Live"
                                value="<?= h($oldInput['reg_full_name'] ?? '') ?>"
                                required
                            >
                        </div>

                        <div class="field-group">
                            <label for="regCurrency" class="field-label">Mata Uang</label>
                            <select id="regCurrency" name="currency" class="form-control">
                                <option value="IDR" <?= $oldCurrency === 'IDR' ? 'selected' : '' ?>>Rupiah (IDR)</option>
                                <option value="PHP" <?= $oldCurrency === 'PHP' ? 'selected' : '' ?>>Peso (PHP)</option>
                            </select>
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="regEmail" class="field-label">Alamat Email</label>
                        <input
                            id="regEmail"
                            name="email"
                            type="email"
                            class="form-control"
                            placeholder="kreator@gmail.com"
                            value="<?= h($oldInput['reg_email'] ?? '') ?>"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="field-group">
                        <label for="regUsername" class="field-label">Link Halaman Dukungan</label>
                        <div class="prefix-group">
                            <span class="prefix-tag">saweria.co/</span>
                            <input
                                id="regUsername"
                                name="username"
                                type="text"
                                placeholder="username"
                                value="<?= h($oldInput['reg_username'] ?? '') ?>"
                                pattern="[a-z0-9._-]+"
                                title="Hanya huruf kecil (a-z), angka (0-9), titik (.), garis bawah (_), atau strip (-)"
                                required
                            >
                        </div>
                    </div>

                    <div class="field-row-equal">
                        <div class="field-group">
                            <label for="regPass" class="field-label">Kata Sandi</label>
                            <div class="input-shell">
                                <input
                                    id="regPass"
                                    name="password"
                                    type="password"
                                    class="form-control has-right-btn"
                                    placeholder="Min. 8 karakter"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="toggle-pass-btn"
                                    aria-label="Tampilkan kata sandi"
                                    onclick="togglePassword('regPass', this)"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="field-group">
                            <label for="regPassConfirm" class="field-label">Konfirmasi</label>
                            <div class="input-shell">
                                <input
                                    id="regPassConfirm"
                                    name="password_confirm"
                                    type="password"
                                    class="form-control has-right-btn"
                                    placeholder="Ulangi sandi"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >
                                <button
                                    type="button"
                                    class="toggle-pass-btn"
                                    aria-label="Tampilkan konfirmasi kata sandi"
                                    onclick="togglePassword('regPassConfirm', this)"
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="regPassError" class="inline-error" role="alert">
                        Konfirmasi kata sandi tidak cocok. Periksa kembali sebelum mendaftar.
                    </div>

                    <label class="check-label">
                        <input type="checkbox" checked required>
                        <span>Saya berusia 17 tahun ke atas dan menyetujui ketentuan kreator Saweria.</span>
                    </label>

                    <button type="submit" class="btn-gold-primary">Daftar &amp; Masuk Dashboard</button>
                </form>

                <div class="panel-switch-footer">
                    Sudah punya akun?
                    <button type="button" class="link-btn" onclick="switchAuthMode('login')">Masuk di sini</button>
                </div>
            </div>
        </div>
    </section>

    <!-- Social / Contact Icon Strip -->
    <nav class="social-icon-strip" aria-label="Kontak dan Media Sosial Saweria">
        <a href="mailto:support@saweria.co" class="social-icon-link" aria-label="Email Saweria" title="Email">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="5" width="18" height="14" rx="2"/>
                <polyline points="3,7 12,13 21,7"/>
            </svg>
        </a>
        <a href="https://instagram.com/saweria_co" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Instagram Saweria" title="Instagram">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="5"/>
                <circle cx="12" cy="12" r="4"/>
                <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
            </svg>
        </a>
        <a href="https://twitter.com/saweriaco" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Twitter Saweria" title="Twitter">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M22.46 6c-.77.35-1.6.58-2.46.69.88-.53 1.56-1.37 1.88-2.38-.83.5-1.75.85-2.72 1.05C18.37 4.5 17.26 4 16 4c-2.35 0-4.27 1.92-4.27 4.29 0 .34.04.67.11.98C8.28 9.09 5.11 7.38 3 4.79c-.37.63-.58 1.37-.58 2.15 0 1.49.75 2.81 1.91 3.56-.71 0-1.37-.2-1.95-.5v.03c0 2.08 1.48 3.82 3.44 4.21a4.22 4.22 0 0 1-1.93.07 4.28 4.28 0 0 0 4 2.98 8.521 8.521 0 0 1-5.33 1.84c-.34 0-.68-.02-1.02-.06C3.44 20.29 5.7 21 8.12 21 16 21 20.33 14.46 20.33 8.79c0-.19 0-.37-.01-.56.84-.6 1.56-1.36 2.14-2.23z"/>
            </svg>
        </a>
        <a href="https://discord.gg/saweria" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Discord Saweria" title="Discord">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M19.27 5.33C17.94 4.71 16.5 4.26 15 4a.09.09 0 0 0-.07.03c-.18.33-.39.76-.53 1.09a16.09 16.09 0 0 0-4.8 0c-.14-.34-.35-.76-.54-1.09-.01-.02-.04-.03-.07-.03-1.5.26-2.93.71-4.27 1.33-.01 0-.02.01-.03.02-2.72 4.07-3.47 8.03-3.1 11.95 0 .02.01.04.03.05 1.8 1.32 3.53 2.12 5.24 2.65.03.01.06 0 .07-.02.4-.55.76-1.13 1.07-1.74.02-.04 0-.08-.04-.09-.57-.22-1.11-.48-1.64-.78-.04-.02-.04-.08-.01-.11.11-.08.22-.17.33-.25.02-.02.05-.02.07-.01 3.44 1.57 7.15 1.57 10.55 0 .02-.01.05-.01.07.01.11.09.22.17.33.26.04.03.04.09-.01.11-.52.31-1.07.56-1.64.78-.04.01-.05.06-.04.09.32.61.68 1.19 1.07 1.74.03.02.06.03.09.02 1.72-.53 3.45-1.33 5.25-2.65.02-.01.03-.03.03-.05.44-4.53-.73-8.46-3.1-11.95-.01-.01-.02-.02-.04-.02zM8.52 14.91c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12 0 1.17-.84 2.12-1.89 2.12zm6.97 0c-1.03 0-1.89-.95-1.89-2.12s.84-2.12 1.89-2.12c1.06 0 1.9.96 1.89 2.12 0 1.17-.83 2.12-1.89 2.12z"/>
            </svg>
        </a>
    </nav>
</main>

<script>
function switchAuthMode(mode) {
    var isRegister = (mode === 'register');
    var panelLogin = document.getElementById('panelLogin');
    var panelReg = document.getElementById('panelRegister');

    if (panelLogin && panelReg) {
        panelLogin.classList.toggle('active', !isRegister);
        panelReg.classList.toggle('active', isRegister);
        document.title = (isRegister ? 'Daftar Kreator' : 'Masuk Kreator') + ' — Saweria Portal';
    }
}

function togglePassword(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input) {
        return;
    }
    var show = (input.type === 'password');
    input.type = show ? 'text' : 'password';
    if (btn) {
        btn.style.color = show ? '#d97706' : '';
    }
}

(function () {
    var regForm = document.getElementById('registerForm');
    var pass = document.getElementById('regPass');
    var passConfirm = document.getElementById('regPassConfirm');
    var passError = document.getElementById('regPassError');

    if (regForm && pass && passConfirm && passError) {
        regForm.addEventListener('submit', function (event) {
            if (pass.value !== passConfirm.value) {
                event.preventDefault();
                passError.classList.add('visible');
                passConfirm.focus();
            } else {
                passError.classList.remove('visible');
            }
        });

        var clearError = function () {
            if (pass.value === passConfirm.value) {
                passError.classList.remove('visible');
            }
        };
        pass.addEventListener('input', clearError);
        passConfirm.addEventListener('input', clearError);
    }
})();

(function () {
    var THEME_KEY = 'sapakreator_theme';
    var root = document.documentElement;
    var btn = document.getElementById('themeToggleBtn');

    function applyTheme(theme) {
        var isDark = theme === 'dark';
        if (isDark) {
            root.setAttribute('data-theme', 'dark');
        } else {
            root.removeAttribute('data-theme');
        }
        if (btn) {
            var label = btn.querySelector('.theme-toggle-label');
            if (label) {
                label.textContent = isDark ? 'Terang' : 'Gelap';
            }
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btn.setAttribute('title', isDark ? 'Ubah ke Tema Terang' : 'Ubah ke Tema Gelap');
        }
    }

    var savedTheme = 'light';
    try {
        var stored = localStorage.getItem(THEME_KEY);
        if (stored === 'dark' || stored === 'light') {
            savedTheme = stored;
        }
    } catch (e) {}

    applyTheme(savedTheme);

    if (btn) {
        btn.addEventListener('click', function () {
            var nextTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            try {
                localStorage.setItem(THEME_KEY, nextTheme);
            } catch (e) {}
            applyTheme(nextTheme);
        });
    }
})();
</script>

</body>
</html>
