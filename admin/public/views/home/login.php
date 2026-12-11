<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/php/session_config.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/php/inc.func.php';

unset($_SESSION['submit']);
if (isset($_COOKIE['username'])) $_SESSION['submit']['username'] = $_COOKIE['username'];
?>
<main class="login-page" role="main">
    <div class="login-shell">
        <section class="login-intro" aria-label="Roll&Rock System">
            <div class="login-brand">
                <img src="assets/rollrock-logo.png" alt="Roll&amp;Rock" class="login-logo">
                <span>Sistem Roll&amp;Rock</span>
            </div>
            <div class="login-intro-copy">
                <p class="login-eyebrow">OPERASIONAL &amp; KEUANGAN</p>
                <h1>Kelola setiap outlet<br><strong>dengan lebih jelas.</strong></h1>
                <p class="login-description">Ruang kerja terpusat untuk penjualan, stok, pembelian, dan detail penting yang menjaga operasional Roll&amp;Rock tetap lancar.</p>
            </div>
            <div class="login-trust"><span class="login-trust-dot"></span> Ruang kerja aman Roll&amp;Rock Indonesia</div>
        </section>

        <section class="login-card" aria-labelledby="login-title">
            <div class="login-card-head">
                <p class="login-card-kicker">SELAMAT DATANG KEMBALI</p>
                <h2 id="login-title">Masuk ke ruang kerja</h2>
                <p>Masukkan detail akun untuk melanjutkan.</p>
            </div>

            <?php echo_err(); ?>
            <form class="login-form" method="post" action="php/do.php?action=dologin" autocomplete="on">
                <div class="login-field">
                    <label for="username">Nama pengguna</label>
                    <div class="login-input-wrap">
                        <span class="glyphicon glyphicon-user" aria-hidden="true"></span>
                        <input type="text" id="username" name="username" autocomplete="username" value="<?php echo htmlspecialchars(get_session_value('submit', 'username'), ENT_QUOTES, 'UTF-8'); ?>" required autofocus>
                    </div>
                </div>
                <div class="login-field">
                    <label for="password">Kata sandi</label>
                    <div class="login-input-wrap">
                        <span class="glyphicon glyphicon-lock" aria-hidden="true"></span>
                        <input ng-attr-type="{{showPassword ? 'text' : 'password'}}" id="password" name="password" autocomplete="current-password" required>
                        <button type="button" class="login-password-toggle" ng-click="showPassword = !showPassword" ng-attr-aria-label="{{showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}}" ng-attr-title="{{showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}}">
                            <span class="glyphicon" ng-class="{'glyphicon-eye-close': showPassword, 'glyphicon-eye-open': !showPassword}" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
                <button type="submit" class="login-submit">Masuk <span class="glyphicon glyphicon-arrow-right" aria-hidden="true"></span></button>
            </form>
            <p class="login-session-note"><span class="glyphicon glyphicon-time" aria-hidden="true"></span> Anda akan tetap masuk hingga 30 hari di perangkat ini.</p>
        </section>
    </div>
</main>
<?php unset($_SESSION['submit']); ?>
