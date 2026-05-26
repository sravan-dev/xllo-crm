<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/activity_logger.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';
  if (TURNSTILE_ENABLED) {
    $captcha_response = $_POST['cf-turnstile-response'] ?? '';
    $captchaCheck = verify_turnstile_token($captcha_response);
    if (!$captchaCheck['ok']) {
      $error = $captchaCheck['message'] ?: 'CAPTCHA verification failed.';
    }
  }
  if (!$email || !$password) {
    $error = 'Email and password are required';
  } else {
    if (!$error) {
      if (login($pdo, $email, $password)) {
        // Log successful login
        $user = current_user();
        log_activity($pdo, 'login', 'User logged in successfully', null, null, $user);

        header('Location: ?page=dashboard');
        exit;
      } else {
        $error = 'Invalid credentials';
        // Log failed login attempt
        log_activity($pdo, 'login_failed', "Failed login attempt for email: $email", null, null, null);
      }
    }
  }
}

require_once __DIR__ . '/_layout.php';
render_header('Login');
?>
<style>
  @import url('https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700&display=swap');

  body.login-page {
    background: #f1f4f8;
    overflow: hidden;
  }

  .auth-shell {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 32px;
  }

  .auth-card {
    display: grid;
    grid-template-columns: 1.05fr 0.95fr;
    width: 96vw;
    max-width: 1400px;
    min-height: 92vh;
    background: #fff;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(15, 23, 42, .12);
  }

  .auth-form {
    padding: 64px 72px;
    font-family: 'Manrope', system-ui, -apple-system, sans-serif;
  }

  .auth-form .brand {
    font-weight: 700;
    font-size: 14px;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: #6b7280;
    margin-bottom: 34px;
  }

  .auth-form .title {
    font-size: 32px;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 10px;
  }

  .auth-form .subtitle {
    color: #6b7280;
    font-size: 14px;
    margin-bottom: 28px;
  }

  .google-btn {
    width: 100%;
    background: #0f0f10;
    color: #fff;
    border: 0;
    border-radius: 12px;
    padding: 12px 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    font-weight: 600;
    box-shadow: 0 8px 18px rgba(0, 0, 0, .18);
  }

  .google-btn img {
    width: 18px;
    height: 18px;
  }

  .login-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 22px 0;
  }

  .login-divider .line {
    flex: 1;
    height: 1px;
    background: #e5e7eb;
  }

  .login-divider .txt {
    color: #9ca3af;
    font-size: 12px;
  }

  .field {
    position: relative;
    margin-bottom: 14px;
  }

  .field input {
    width: 100%;
    padding: 13px 14px 13px 42px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    background: #f8fafc;
    font-size: 14px;
  }

  .field input:focus {
    outline: none;
    border-color: #0f172a;
    box-shadow: 0 0 0 3px rgba(15, 23, 42, .12);
    background: #fff;
  }

  .field .icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    font-size: 14px;
  }

  .login-btn {
    width: 100%;
    padding: 12px 14px;
    border-radius: 12px;
    border: 1px solid #d1d5db;
    background: #f1f5f9;
    color: #0f172a;
    font-weight: 700;
    box-shadow: 0 10px 18px rgba(15, 23, 42, .08);
    transition: all .15s ease;
  }

  .login-btn:hover {
    filter: brightness(.98);
    transform: translateY(-1px);
  }

  .login-meta {
    text-align: center;
    margin-top: 16px;
    font-size: 12px;
    color: #6b7280;
  }

  .login-meta a {
    color: #0f172a;
    font-weight: 600;
  }

  .login-captcha {
    display: flex;
    justify-content: center;
    margin-top: 16px;
  }

  .login-captcha .cf-turnstile {
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 8px 16px rgba(0, 0, 0, .12);
  }

  .login-captcha .cf-turnstile iframe {
    border-radius: 12px !important;
  }

  .auth-art {
    position: relative;
    min-height: 100%;
    background: url('https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=1400&q=80') center/cover no-repeat;
  }

  .auth-art::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(0, 0, 0, .05), rgba(0, 0, 0, .25));
  }

  .auth-art .badge {
    position: absolute;
    bottom: 16px;
    left: 18px;
    color: #fff;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
    z-index: 1;
  }

  .auth-art .badge .dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #a855f7;
    box-shadow: 0 0 0 6px rgba(168, 85, 247, .25);
  }

  @media (max-width: 900px) {
    .auth-shell {
      padding: 24px;
    }

    .auth-card {
      grid-template-columns: 1fr;
      border-radius: 16px;
      min-height: auto;
    }

    .auth-art {
      display: none;
    }

    .auth-form {
      padding: 34px 26px;
    }
  }

  .container {
    max-width: 78% !important;
    margin-top: -27px !important
  }

  .card.card-primary {
    border: 1px solid #ffffff !important;
  }

  .card {
    box-shadow: none !important;
    margin-bottom: 0px !important;
    background: #ff000000 !important;
  }

  .show-password-wrapper {
    margin-bottom: 16px;
    margin-top: -4px;
  }

  .show-password-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #6b7280;
    cursor: pointer;
    user-select: none;
  }

  .show-password-label input[type="checkbox"] {
    width: 16px;
    height: 16px;
    cursor: pointer;
    accent-color: #0f172a;
  }

  .show-password-label i {
    font-size: 14px;
    color: #9ca3af;
  }

  .show-password-label:hover {
    color: #0f172a;
  }

  .show-password-label:hover i {
    color: #0f172a;
  }
</style>

<div class="auth-shell">
  <div class="auth-card">
    <div class="auth-form">
      <div class="title"><?= e(app_setting('app_title', 'PIXMATE CRM')) ?></div>
      <div class="subtitle">Access your workspace and keep things moving.</div>



      <div class="login-divider">

      </div>

      <?php if ($error): ?>
        <div class="alert alert-danger my-2"><?= e($error) ?></div><?php endif; ?>
      <form method="post" style="margin-top:6px;">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <div class="field">
          <span class="icon"><i class="far fa-envelope"></i></span>
          <input type="email" name="email" placeholder="Your Email" required>
        </div>
        <div class="field">
          <span class="icon"><i class="fas fa-lock"></i></span>
          <input type="password" name="password" id="passwordField" placeholder="Your Password" required>
        </div>
        <div class="show-password-wrapper">
          <label class="show-password-label">
            <input type="checkbox" id="showPasswordCheckbox">
            <i class="far fa-eye"></i>
            <span>Show Password</span>
          </label>
        </div>

        <?php if (TURNSTILE_ENABLED): ?>
          <div class="form-group login-captcha">
            <div class="cf-turnstile" data-sitekey="<?= e(TURNSTILE_SITE_KEY) ?>"></div>
          </div>
          <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
        <?php endif; ?>

        <button class="login-btn" type="submit">Log in</button>
      </form>

      <script>
        // Show/Hide Password Toggle
        (function () {
          const checkbox = document.getElementById('showPasswordCheckbox');
          const passwordField = document.getElementById('passwordField');
          const eyeIcon = document.querySelector('.show-password-label i');

          if (checkbox && passwordField && eyeIcon) {
            checkbox.addEventListener('change', function () {
              if (this.checked) {
                passwordField.type = 'text';
                eyeIcon.classList.remove('fa-eye');
                eyeIcon.classList.add('fa-eye-slash');
              } else {
                passwordField.type = 'password';
                eyeIcon.classList.remove('fa-eye-slash');
                eyeIcon.classList.add('fa-eye');
              }
            });
          }
        })();
      </script>

    </div>

    <div class="auth-art">

    </div>
  </div>
</div>
<?php render_footer();
