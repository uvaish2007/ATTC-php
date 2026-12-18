<?php
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/icons.php';   require_once __DIR__ . '/models/Target.php';
require_once __DIR__ . '/models/PasswordResetRequest.php';   
auth_boot();

$error = '';
$email = '';
$selectedRole = '';
$showStep3 = false;

// FEAT-11: the password-request panel's own messages, kept apart from the
// login form's $error so one never appears under the other's heading.
$prError  = '';
$prNotice = '';
$prOpen   = false;   
if (is_logged_in()) {
    $currUser = current_user();
    if ($currUser && $currUser['role'] === 'Admin' && !admin_year_gate_passed()) {
        $showStep3 = true;
        $selectedRole = 'Admin';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // User navigated to login page while already logged in — clear the
        // session identity so they can pick a new role and authenticate fresh.
        // We only unset the user key (rather than calling logout()) because
        // the session must stay active for CSRF tokens used later on this page.
        unset($_SESSION['user']);
    } else {
        redirect('/dashboard.php');
    }
}

$roles = [
    'Admin'       => ['icon' => 'shield',     'desc' => 'Full system access, manage users & departments'],
    'Principal'   => ['icon' => 'eye',        'desc' => 'Institution-wide overview & reports (Principal / Director)'],
    'Dean'        => ['icon' => 'award',      'desc' => 'Academic oversight & institution-wide approvals'],
    'HoD'         => ['icon' => 'graduation', 'desc' => 'Department head, approve records'],
    'Coordinator' => ['icon' => 'target',     'desc' => 'Upload data & generate reports'],
    'Faculty'     => ['icon' => 'user',       'desc' => 'Submit academic records & track status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) input('action') === 'password_reset_request') {
    $prOpen = true;

    if (!csrf_verify()) {
        $prError = 'Your session or security token has expired. Please reload the page and try again.';
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    } else {
        $identifier = trim((string) input('identifier'));

        if ($identifier === '') {
            $prError = 'Enter the username or email you sign in with.';
        } elseif (!password_reset_request_session_allowed()) {
            $prNotice = PASSWORD_RESET_GENERIC_REPLY;
        } else {
            password_reset_request_session_record();
            // The result is deliberately discarded: it says whether an account
            // matched, which is exactly what must not reach this page.
            password_reset_request_create($identifier, (string) input('message'));
            $prNotice = PASSWORD_RESET_GENERIC_REPLY;
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Your session or security token has expired. Please try logging in again.';
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $selectedRole = trim((string) input('role'));
    } else {
        $email        = trim((string) input('email'));
        $password     = trim((string) input('password'));
        $selectedRole = trim((string) input('role'));

        $now = time();
        $recentFailures = array_filter($_SESSION['login_failures'] ?? [], fn($t) => $t > $now - 300);
        if (count($recentFailures) >= 10) {
            $error = 'Too many failed login attempts. Please wait 5 minutes before trying again.';
        } elseif ($selectedRole === '') {
            $error = 'Please select your role before logging in.';
        } else {
            $failReason = null;
            $user = attempt_login($email, $password, $selectedRole, $failReason);

            if (!$user && $failReason && str_starts_with($failReason, 'role_mismatch:')) {
                $user = attempt_login($email, $password, null, $failReason);
            }

            if ($user) {
                unset($_SESSION['login_failures']);
                admin_year_gate_set();
                $return = trim((string) input('return'));
                if ($return !== '' && str_starts_with($return, '/') && !str_starts_with($return, '//') && !str_starts_with($return, '/\\')) {
                    redirect($return);
                }
                redirect('/dashboard.php');
            } elseif ($failReason === 'deactivated') {
                $error = 'Your account has been deactivated. Please contact an administrator.';
            } else {
                $recentFailures[] = $now;
                $_SESSION['login_failures'] = $recentFailures;
                $error = 'Invalid email or password.';
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login · ATTS IQAC</title>
  <?php require __DIR__ . '/inc/favicon.php'; ?>
  <meta name="theme-color" content="#131D3B">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
  <style>
    /* ---- Role picker (step 1) -------------------------------------------
       Cards two-up; the last one spans the row when the count is odd, so the
       grid never ends on a ragged half-row. Descriptions wrap rather than
       truncate, so nothing about a role is hidden. */
    .role-selector { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
    .role-card {
      position:relative; display:flex; align-items:center; gap:11px;
      padding:12px 26px 12px 13px; border:1px solid var(--hairline); border-radius:var(--r-lg);
      cursor:pointer; background:var(--surface);
      transition:border-color var(--dur) var(--ease), background var(--dur) var(--ease),
                 box-shadow var(--dur) var(--ease), transform var(--dur) var(--ease-out);
    }
    .role-card:hover { border-color:var(--navy-200); box-shadow:var(--shadow-card); transform:translateY(-1px); }
    .role-card.selected { border-color:var(--orange-500); background:var(--orange-50); box-shadow:var(--ring); transform:none; }
    .role-card.selected .role-icon { background:var(--orange-500); color:#fff; box-shadow:var(--shadow-brand); }
    .role-card input { position:absolute; opacity:0; pointer-events:none; }
    .role-icon {
      width:34px; height:34px; border-radius:var(--r-md); flex-shrink:0;
      display:grid; place-items:center; background:var(--navy-50); color:var(--navy-600);
      transition:background var(--dur) var(--ease), color var(--dur) var(--ease), box-shadow var(--dur) var(--ease);
    }
    .role-card .role-txt  { display:block; min-width:0; }
    .role-card .role-name { display:block; font-size:13px; font-weight:600; color:var(--ink); line-height:1.2; }
    .role-card .role-desc { display:block; font-size:10.5px; color:var(--ink-faint); line-height:1.35; margin-top:2px; }
    .role-card:last-child:nth-child(odd) { grid-column:span 2; }
    /* A tick in the corner, so the choice is not carried by colour alone. */
    .role-tick {
      position:absolute; top:8px; right:8px; width:16px; height:16px; border-radius:var(--r-pill);
      background:var(--orange-500); color:#fff; display:grid; place-items:center;
      opacity:0; transform:scale(.6);
      transition:opacity var(--dur) var(--ease), transform var(--dur) var(--ease-out);
    }
    .role-card.selected .role-tick { opacity:1; transform:scale(1); }

    /* ---- Step indicator -------------------------------------------------- */
    .login-steps { display:flex; gap:6px; margin:18px 0 22px; }
    .login-step { flex:1; height:3px; border-radius:var(--r-pill); background:var(--navy-100);
      overflow:hidden; position:relative; }
    .login-step::after {
      content:""; position:absolute; inset:0; border-radius:inherit; background:var(--orange-500);
      transform:scaleX(0); transform-origin:left; transition:transform var(--dur-slow) var(--ease-out);
    }
    .login-step.active::after { transform:scaleX(1); }

    .step-label { font-size:12.5px; font-weight:500; color:var(--ink-muted); margin-bottom:10px; }
    .step-content { animation:fadeInUp .34s var(--ease-out); }
    @keyframes fadeInUp {
      from { opacity:0; transform:translateY(8px); }
      to   { opacity:1; transform:translateY(0); }
    }
    .login-back { display:flex; align-items:center; gap:10px; margin-bottom:18px; }
    .btn-block { width:100%; }

    @media (max-width:420px) {
      .role-selector { grid-template-columns:1fr; }
      .role-card:last-child:nth-child(odd) { grid-column:auto; }
    }

    /* Password field with show/hide toggle */
    .password-field-wrap {
      position:relative;
      display:flex;
      align-items:center;
      width:100%;
    }
    .password-field-wrap .input {
      padding-right:44px;
    }
    .password-toggle-btn {
      position:absolute;
      right:8px;
      top:50%;
      transform:translateY(-50%);
      display:inline-flex;
      align-items:center;
      justify-content:center;
      width:32px;
      height:32px;
      background:none;
      border:none;
      border-radius:8px;
      color:var(--ink-muted);
      cursor:pointer;
      transition:color .15s ease, background-color .15s ease;
      padding:0;
    }
    .password-toggle-btn:hover {
      color:var(--orange-500);
      background:var(--orange-50);
    }
    .password-toggle-btn:focus-visible { outline:none; box-shadow:var(--ring); }
    .password-toggle-btn svg {
      display:block;
    }

    /* ---- FEAT-11: "Request Admin to Change Password" ---------------------
       Sits under the card's form, visible at both steps, and reads as help
       rather than a second way in — so it never competes with Login. */
    .login-help {
      display:flex; align-items:center; justify-content:center; gap:8px;
      flex-wrap:wrap; text-align:center;
      margin-top:18px; padding-top:16px; border-top:1px solid var(--hairline);
    }
    .login-help-k { font-size:12.5px; color:var(--ink-faint); }
    .login-help-btn { font-size:12.5px; font-weight:600; color:var(--orange-600); padding:4px 8px; }
    .login-help-btn:hover { color:var(--orange-700); background:var(--orange-50); }
    .login-brand-logo {
      max-width: 380px;
      width: 92%;
      height: auto;
      max-height: 76px;
      object-fit: contain;
      display: block;
      margin: 0 auto;
      filter: drop-shadow(0 2px 8px rgba(0,0,0,0.25));
    }
    .login-iqac-badge {
      display: inline-block;
      transition: transform 0.3s ease, filter 0.3s ease;
    }
    .login-iqac-badge:hover {
      transform: translateY(-2px) scale(1.03);
      filter: drop-shadow(0 6px 18px rgba(255,100,20,0.3));
    }
  </style>
</head>
<body>
<div class="login-wrap">

  <div class="login-brand" style="display:flex; flex-direction:column; justify-content:space-between; align-items:center; text-align:center;">
    <div style="flex:1;"></div>
    <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; width:100%; margin:auto 0; gap:16px;">
      <picture>
        <source srcset="<?= e(url('assets/img/msec-autonomous-banner-white.webp')) ?>" type="image/webp">
        <img src="<?= e(url('assets/img/msec-autonomous-banner-white.png')) ?>" alt="Mohamed Sathak Engineering College" class="login-brand-logo">
      </picture>
      <div class="login-iqac-badge" style="margin:2px 0;">
        <picture>
          <source srcset="<?= e(url('assets/img/iqac-logo-badge.webp')) ?>" type="image/webp">
          <img src="<?= e(url('assets/img/iqac-logo-badge.png')) ?>" alt="Official IQAC Logo" style="height:86px; width:auto; max-width:210px; object-fit:contain; border-radius:14px; filter:drop-shadow(0 4px 14px rgba(0,0,0,0.35));">
        </picture>
      </div>
      <div style="display:inline-block; font-size:11.5px; font-weight:700; letter-spacing:0.12em; text-transform:uppercase; color:var(--orange-400); background:rgba(255,79,1,0.14); border:1px solid rgba(255,79,1,0.28); padding:4px 16px; border-radius:999px;">
        ATTS IQAC PORTAL
      </div>
      <h2 style="font-size:clamp(30px, 3.4vw, 40px); line-height:1.2; font-weight:700; letter-spacing:-.025em; text-align:center; margin:0;">
        Academic Target<br>Tracking System
      </h2>
    </div>
    <div class="foot" style="flex:1; display:flex; align-items:flex-end; justify-content:center; text-align:center; letter-spacing:0.08em; text-transform:uppercase; padding-bottom:8px;">
      Internal Quality Assurance Cell
    </div>
  </div>

  <div class="login-form-side">
    <div class="login-card">
      <div style="display:flex; align-items:center; gap:10px; margin-bottom:14px;">
        <picture>
          <source srcset="<?= e(url('assets/img/iqac-logo.webp')) ?>" type="image/webp">
          <img src="<?= e(url('assets/img/iqac-logo.png')) ?>" alt="IQAC" style="height:32px; width:auto; object-fit:contain;">
        </picture>
        <div>
          <div style="font-size:11px; font-weight:700; letter-spacing:0.08em; text-transform:uppercase; color:var(--orange-600); line-height:1.2;">MSEC IQAC PORTAL</div>
          <div style="font-size:11px; color:var(--ink-faint); line-height:1.2;">Internal Quality Assurance Cell</div>
        </div>
      </div>
      <h1 id="loginTitle">Login</h1>
      <p class="lead" id="loginSubtitle">Select your role and enter credentials to access the portal.</p>

      <!-- Step indicators -->
      <div class="login-steps">
        <div class="login-step active" id="step1-bar"></div>
        <div class="login-step" id="step2-bar"></div>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-error"><?= icon('alert-triangle', 16) ?><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <?php  ?>
      <?php if ($prNotice): ?>
        <div class="alert alert-success"><?= icon('check', 16) ?><span><?= e($prNotice) ?></span></div>
      <?php endif; ?>
      <?php if ($prError): ?>
        <div class="alert alert-error"><?= icon('alert-triangle', 16) ?><span><?= e($prError) ?></span></div>
      <?php endif; ?>

      <form method="post" id="loginForm">
        <?= csrf_field() ?>
        <input type="hidden" name="role" id="roleInput" value="<?= e($selectedRole) ?>">
        <input type="hidden" name="return" value="<?= e(input('return')) ?>">

        <!-- Step 1: Role selector -->
        <div id="step1" class="step-content">
          <div class="step-label">Select your role</div>
          <div class="role-selector">
            <?php foreach ($roles as $roleName => $info): ?>
              <label class="role-card <?= $selectedRole === $roleName ? 'selected' : '' ?>" data-role="<?= e($roleName) ?>">
                <input type="radio" name="role_select" value="<?= e($roleName) ?>" <?= $selectedRole === $roleName ? 'checked' : '' ?>>
                <span class="role-icon"><?= icon($info['icon'], 16) ?></span>
                <span class="role-txt">
                  <span class="role-name"><?= e($roleName) ?></span>
                  <span class="role-desc"><?= e($info['desc']) ?></span>
                </span>
                <span class="role-tick"><?= icon('check', 10) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <button type="button" class="btn btn-primary btn-block" id="nextBtn" style="margin-top:14px" <?= $selectedRole ? '' : 'disabled' ?>>
            Continue <?= icon('arrow-right', 16) ?>
          </button>
        </div>

        <!-- Step 2: Credentials -->
        <div id="step2" class="step-content" style="display:none">
          <div class="login-back">
            <button type="button" class="btn btn-ghost btn-sm" id="backBtn" style="padding:0 10px">
              <?= icon('arrow-left', 14) ?> Back
            </button>
            <span class="badge badge-brand" id="selectedRoleBadge"></span>
          </div>

          <div class="field">
            <label for="email">Email or Username</label>
            <input class="input" type="text" id="email" name="email" placeholder="you@college.edu"
                   autocomplete="username" value="<?= e($email) ?>" required>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <div class="password-field-wrap">
              <input class="input" type="password" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
              <button type="button" class="password-toggle-btn" id="togglePasswordBtn" aria-label="Show password" title="Show password">
                <span class="eye-show"><?= icon('eye', 18) ?></span>
                <span class="eye-hide" style="display:none;"><?= icon('eye-off', 18) ?></span>
              </button>
            </div>
          </div>

          <button type="submit" class="btn btn-primary btn-block" id="step2SubmitBtn" style="height:46px; margin-top:16px">
            Login
          </button>
        </div>
      </form>

      <?php  ?>
      <div class="login-help">
        <span class="login-help-k">Forgot your password?</span>
        <button type="button" class="btn btn-ghost btn-sm login-help-btn" id="pwReqOpen">
          <?= icon('key', 15) ?> Request Admin to Change Password
        </button>
      </div>
    </div>
  </div>

</div>

<!-- FEAT-11: request form. Raises a Pending ticket for the Administrator;
     it never changes a password here. -->
<dialog class="modal" id="pwReqDlg" style="max-width:30rem">
  <form method="post" id="pwReqForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password_reset_request">

    <div class="modal-head">
      <div>
        <h3>Request Admin to Change Password</h3>
        <div class="msub">The Administrator will review your request and set a new password.</div>
      </div>
    </div>

    <div class="modal-body">
      <div class="field">
        <label for="pr-identifier">Username / Email <span class="req">*</span></label>
        <input class="input" type="text" name="identifier" id="pr-identifier" required
               autocomplete="username" placeholder="you@college.edu or username (e.g. admin)"
               value="<?= e($prError ? (string) input('identifier') : '') ?>">
      </div>
      <div class="field">
        <label for="pr-message">Message (optional)</label>
        <textarea class="input textarea" name="message" id="pr-message" rows="3" maxlength="2000"
                  placeholder="Anything that helps the Administrator identify you or understand the problem…"><?= e($prError ? (string) input('message') : '') ?></textarea>
      </div>
      <div class="card-sub" style="font-size:12px; line-height:1.5">
        You will not be able to set the password yourself. The Administrator
        changes it and tells you the new one.
      </div>
    </div>

    <div class="modal-foot">
      <button type="button" class="btn btn-outline btn-sm" onclick="this.closest('dialog').close()">Cancel</button>
      <button type="submit" class="btn btn-primary btn-sm">Submit Request</button>
    </div>
  </form>
</dialog>

<script>
  const roleCards = document.querySelectorAll('.role-card');
  const roleInput = document.getElementById('roleInput');
  const nextBtn = document.getElementById('nextBtn');
  const backBtn = document.getElementById('backBtn');
  const step2SubmitBtn = document.getElementById('step2SubmitBtn');
  const step1 = document.getElementById('step1');
  const step2 = document.getElementById('step2');
  const step1Bar = document.getElementById('step1-bar');
  const step2Bar = document.getElementById('step2-bar');
  const roleBadge = document.getElementById('selectedRoleBadge');
  const emailInput = document.getElementById('email');
  const passwordInput = document.getElementById('password');
  const loginForm = document.getElementById('loginForm');
  const togglePasswordBtn = document.getElementById('togglePasswordBtn');
  const eyeShow = togglePasswordBtn ? togglePasswordBtn.querySelector('.eye-show') : null;
  const eyeHide = togglePasswordBtn ? togglePasswordBtn.querySelector('.eye-hide') : null;

  if (emailInput) {
    emailInput.addEventListener('blur', () => {
      emailInput.value = emailInput.value.trim();
    });
  }
  if (passwordInput) {
    passwordInput.addEventListener('blur', () => {
      passwordInput.value = passwordInput.value.trim();
    });
  }

  roleCards.forEach(card => {
    card.addEventListener('click', () => {
      roleCards.forEach(c => c.classList.remove('selected'));
      card.classList.add('selected');
      card.querySelector('input').checked = true;
      roleInput.value = card.dataset.role;
      nextBtn.disabled = false;
    });
  });

  nextBtn.addEventListener('click', () => {
    step1.style.display = 'none';
    step2.style.display = 'block';
    step2.style.animation = 'none';
    step2.offsetHeight; // trigger reflow
    step2.style.animation = 'fadeInUp .3s ease';
    step2Bar.classList.add('active');
    roleBadge.textContent = roleInput.value;
    emailInput.focus();
  });

  backBtn.addEventListener('click', () => {
    step2.style.display = 'none';
    step1.style.display = 'block';
    step1.style.animation = 'none';
    step1.offsetHeight;
    step1.style.animation = 'fadeInUp .3s ease';
    step2Bar.classList.remove('active');

    if (passwordInput.type === 'text') {
      passwordInput.type = 'password';
      if (eyeShow && eyeHide) {
        eyeShow.style.display = 'inline-flex';
        eyeHide.style.display = 'none';
      }
      togglePasswordBtn.setAttribute('aria-label', 'Show password');
      togglePasswordBtn.title = 'Show password';
    }
  });

  if (togglePasswordBtn && passwordInput) {
    togglePasswordBtn.addEventListener('click', () => {
      const isCurrentlyPassword = passwordInput.type === 'password';
      passwordInput.type = isCurrentlyPassword ? 'text' : 'password';

      if (eyeShow && eyeHide) {
        eyeShow.style.display = isCurrentlyPassword ? 'none' : 'inline-flex';
        eyeHide.style.display = isCurrentlyPassword ? 'inline-flex' : 'none';
      }

      const newLabel = isCurrentlyPassword ? 'Hide password' : 'Show password';
      togglePasswordBtn.setAttribute('aria-label', newLabel);
      togglePasswordBtn.title = newLabel;
      passwordInput.focus();
    });
  }


  loginForm.addEventListener('submit', (e) => {
    // If step 1 (role picker) is still showing, the user pressed Enter before
    // reaching the credentials form.  Block the submission and advance to
    // step 2 instead — this prevents browser-autofilled credentials from the
    // wrong role being sent.
    if (step1.style.display !== 'none') {
      e.preventDefault();
      if (!nextBtn.disabled) {
        nextBtn.click();
      }
      return;
    }

    if (emailInput) emailInput.value = emailInput.value.trim();
    if (passwordInput) passwordInput.value = passwordInput.value.trim();

    if (step2SubmitBtn && step2SubmitBtn.disabled) {
      e.preventDefault();
      return;
    }
    if (step2SubmitBtn) {
      step2SubmitBtn.disabled = true;
      step2SubmitBtn.textContent = 'Logging In...';
    }
  });

  // Refresh page if restored from browser back-forward cache (bfcache)
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
      window.location.reload();
    }
  });

  (function () {
    var open = document.getElementById('pwReqOpen');
    var dlg  = document.getElementById('pwReqDlg');
    if (!open || !dlg) return;

    open.addEventListener('click', function () {
      dlg.showModal();
      var id = document.getElementById('pr-identifier');
      if (id) id.focus();
    });

    var form = document.getElementById('pwReqForm');
    if (form) {
      form.addEventListener('submit', function () {
        var id = document.getElementById('pr-identifier');
        if (id) id.value = id.value.trim();
      });
    }
    <?php if ($prOpen && $prError): ?>
      dlg.showModal();
    <?php endif; ?>
  })();
  <?php if ($error && $selectedRole): ?>
    step1.style.display = 'none';
    step2.style.display = 'block';
    step2Bar.classList.add('active');
    roleBadge.textContent = '<?= e($selectedRole) ?>';
    emailInput.focus();
  <?php endif; ?></script>
</body>
</html>
