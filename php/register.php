<?php

require_once __DIR__ . '/../config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_set_cookie_params([
		'httponly' => true,
		'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
		'samesite' => 'Lax',
	]);
	session_start();
}

$errors = [];
$fieldErrors = [];
$role = (string) ($_POST['role'] ?? 'student');
if (!in_array($role, ['student', 'evaluator'], true)) {
	$role = 'student';
}
$studentIdNumber = strtoupper(trim((string) ($_POST['student_id_number'] ?? '')));
$employeeIdNumber = strtoupper(trim((string) ($_POST['employee_id_number'] ?? '')));
$groupName = trim((string) ($_POST['group_name'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$department = trim((string) ($_POST['department'] ?? 'Information Technology (IT)'));

if (!empty($_SESSION['user'])) {
	$destinations = [
		'dean' => '../dean/dashboard.php',
		'evaluator' => '../evaluator/dashboard.php',
		'student' => '../students/student_dashboard.php',
		'adviser' => '../adviser/dashboard.php',
	];
	$redirect = $destinations[$_SESSION['user']['role'] ?? ''] ?? '../index.php';
	header('Location: ' . $redirect);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!csrf_check($_POST['csrf'] ?? '')) {
		$errors[] = 'Your session expired. Refresh the page and try again.';
	} else {
		$submittedRole = (string) ($_POST['role'] ?? '');
		if (!in_array($submittedRole, ['student', 'evaluator'], true)) {
			$fieldErrors['role'] = 'Select a valid account role.';
		} else {
			$role = $submittedRole;
		}
		$studentIdNumber = strtoupper(trim((string) ($_POST['student_id_number'] ?? '')));
		$employeeIdNumber = strtoupper(trim((string) ($_POST['employee_id_number'] ?? '')));
		$groupName = trim((string) ($_POST['group_name'] ?? ''));
		$email = strtolower(trim((string) ($_POST['email'] ?? '')));
		$department = trim((string) ($_POST['department'] ?? ''));
		$password = (string) ($_POST['password'] ?? '');
		$confirmPassword = (string) ($_POST['confirm_password'] ?? '');
		$identityId = $role === 'student' ? $studentIdNumber : $employeeIdNumber;
		$identityField = $role === 'student' ? 'student_id_number' : 'employee_id_number';
		$identityLabel = $role === 'student' ? 'Student ID Number' : 'Employee ID Number';

		if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,49}$/', $identityId)) {
			$fieldErrors[$identityField] = 'Enter a valid ' . $identityLabel . ' using at least 3 letters, numbers, or hyphens.';
		}
		if ($role === 'student' && ($groupName === '' || strlen($groupName) > 200)) {
			$fieldErrors['group_name'] = 'Enter a Group Name (up to 200 characters).';
		}
		if ($email === '' || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$fieldErrors['email'] = 'Enter a valid email address.';
		} elseif (!is_csucc_email($email)) {
			$fieldErrors['email'] = 'Only @csucc.edu.ph email addresses can register.';
		}
		if (strlen($department) > 100) {
			$fieldErrors['department'] = 'Department / Program must be 100 characters or fewer.';
		}
		$passwordLength = function_exists('mb_strlen') ? mb_strlen($password, 'UTF-8') : strlen($password);
		if ($passwordLength < 8) {
			$fieldErrors['password'] = 'Password must be at least 8 characters long.';
		}
		if ($confirmPassword === '') {
			$fieldErrors['confirm_password'] = 'Please confirm your password.';
		} elseif ($password !== $confirmPassword) {
			$fieldErrors['confirm_password'] = 'Passwords do not match.';
		}

		if (!$fieldErrors) {
			$emailQuery = $pdo->prepare('SELECT id, email, password_hash, role, student_id_number, student_approved_at FROM users WHERE email = ? LIMIT 1');
			$emailQuery->execute([$email]);
			$existingEmail = $emailQuery->fetch(PDO::FETCH_ASSOC) ?: null;

			$idQuery = $pdo->prepare('SELECT id FROM users WHERE ' . $identityField . ' = ? LIMIT 1');
			$idQuery->execute([$identityId]);
			$existingIdentityId = $idQuery->fetchColumn();

			$pendingAccount = null;
			if ($existingEmail || $existingIdentityId !== false) {
				$bothMatch = $role === 'student'
					&& $existingEmail
					&& $existingIdentityId !== false
					&& (int) $existingEmail['id'] === (int) $existingIdentityId
					&& $existingEmail['role'] === 'student'
					&& $existingEmail['student_approved_at'] === null
					&& hash_equals(strtolower((string) $existingEmail['email']), $email)
					&& hash_equals((string) $existingEmail['student_id_number'], $studentIdNumber)
					&& password_verify($password, (string) $existingEmail['password_hash']);

				if ($bothMatch) {
					$pendingAccount = $existingEmail;
					$pdo->prepare('UPDATE users SET group_name = ?, department = ? WHERE id = ? AND role = \'student\' AND student_approved_at IS NULL')
						->execute([$groupName, $department ?: null, (int) $pendingAccount['id']]);
				} else {
					if ($existingEmail) {
						$fieldErrors['email'] = $role === 'student'
							? 'An account with this email already exists. If the student account is still pending approval, use the same Student ID and password.'
							: 'An account with this email already exists.';
					}
					if ($existingIdentityId !== false) {
						$fieldErrors[$identityField] = 'An account with this ' . $identityLabel . ' already exists.';
					}
				}
			}

			if (!$fieldErrors) {
				try {
					if (!$pendingAccount) {
						$hash = password_hash($password, PASSWORD_DEFAULT);
						if ($role === 'student') {
							$accountId = generate_account_id($pdo, 'student');
							$insert = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, account_id, department, can_evaluate, student_id_number, group_name) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)');
							$insert->execute([
								'Student ' . $studentIdNumber,
								$email,
								$hash,
								'student',
								$accountId,
								$department ?: null,
								$studentIdNumber,
								$groupName,
							]);
						} else {
							$accountId = generate_account_id($pdo, 'evaluator');
							$insert = $pdo->prepare('INSERT INTO users (full_name, email, password_hash, role, account_id, department, can_evaluate, employee_id_number) VALUES (?, ?, ?, ?, ?, ?, 0, ?)');
							$insert->execute([
								'Evaluator ' . $employeeIdNumber,
								$email,
								$hash,
								'evaluator',
								$accountId,
								$department ?: null,
								$employeeIdNumber,
							]);
						}
					}

					if ($role === 'student') {
						$_SESSION['approval_pending_notice'] = 'Registration is complete. Your student account is waiting for Chairperson approval before you can sign in.';
						header('Location: ../index.php?approval_pending=1');
					} else {
						$_SESSION['registration_success'] = ['login_id' => $employeeIdNumber];
						header('Location: ../index.php?registered=1');
					}
					exit;
				} catch (PDOException $exception) {
					if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
						$message = strtolower((string) $exception->getMessage());
						$duplicateIdentity = str_contains($message, $identityField);
						$fieldErrors[$duplicateIdentity ? $identityField : 'email'] =
							$duplicateIdentity
								? 'An account with this ' . $identityLabel . ' already exists.'
								: 'An account with this email already exists.';
					} else {
						error_log('[registration] Could not create account: ' . $exception->getMessage());
						$errors[] = 'We could not save your registration. Please try again later.';
					}
				}
			}
		}
	}
}

$requestPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$assetPrefix = str_contains($requestPath, '/php/') ? '../' : '';
$firstInvalidField = (string) array_key_first($fieldErrors);
$registrationOverline = $role === 'student' ? 'STUDENT ACCOUNT REGISTRATION' : 'EVALUATOR ACCOUNT REGISTRATION';
$registrationNote = $role === 'student'
	? 'Email confirmation is not required. Chairperson approval is required before you can sign in.'
	: 'Email confirmation is not required.';
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Create Account | Fuzzy Score</title>
	<link rel="stylesheet" href="<?= $assetPrefix ?>assets/style.css?v=20261202-csucc-register2">
	<link rel="icon" type="image/png" href="<?= $assetPrefix ?>images_bgnd/favicon.png">
</head>
<body class="register-page">
	<header class="register-header">
		<a class="register-brand" href="<?= $assetPrefix ?>index.php" aria-label="Back to home">
			<img class="register-brand-mark" src="<?= $assetPrefix ?>images_bgnd/CSUCC%20LOGO.png" alt="">
			<span><strong>CAPSTONE EVALUATION SYSTEM</strong><small>BSIT CAPSTONE PORTAL</small></span>
		</a>
		<nav class="register-nav" aria-label="Register navigation">
			<a href="<?= $assetPrefix ?>index.php#about">About</a>
			<a href="<?= $assetPrefix ?>index.php#system">System</a>
			<a href="<?= $assetPrefix ?>index.php#contact">Contact</a>
			<a class="register-login-link" href="<?= $assetPrefix ?>index.php#login">Log in <span aria-hidden="true">→</span></a>
		</nav>
	</header>

	<main class="register-main">
		<section class="register-card" aria-labelledby="register-title">
			<div class="register-heading">
				<div class="register-heading-icon" aria-hidden="true">+</div>
				<div>
					<p class="register-overline"><?= esc($registrationOverline) ?></p>
					<h1 id="register-title">Create your account</h1>
					<p><?= esc($registrationNote) ?></p>
				</div>
			</div>

			<?php if ($errors): ?>
				<div class="register-alert" role="alert">
					<?php foreach ($errors as $error): ?><div><?= esc($error) ?></div><?php endforeach; ?>
				</div>
			<?php endif; ?>
			<form class="register-form" method="post" novalidate>
				<input type="hidden" name="csrf" value="<?= esc(csrf_token()) ?>">
				<div class="register-column">
					<div id="student-identity-field" <?= $role === 'student' ? '' : 'hidden' ?>>
						<label for="student_id_number">Student ID Number <small>Required</small></label>
						<input id="student_id_number" name="student_id_number" type="text" value="<?= esc($studentIdNumber) ?>" placeholder="Enter your student ID number" maxlength="50" autocomplete="off" pattern="[A-Za-z0-9][A-Za-z0-9-]{2,49}" aria-describedby="student-id-feedback" aria-invalid="<?= isset($fieldErrors['student_id_number']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['student_id_number']) ? 'class="is-invalid" data-server-error="1"' : '' ?> <?= $role === 'student' ? 'required' : 'disabled' ?>>
						<p class="register-field-feedback <?= isset($fieldErrors['student_id_number']) ? 'is-invalid' : '' ?>" id="student-id-feedback" aria-live="polite"><?= esc($fieldErrors['student_id_number'] ?? 'Use at least 3 letters, numbers, or hyphens.') ?></p>
					</div>
					<div id="employee-identity-field" <?= $role === 'evaluator' ? '' : 'hidden' ?>>
						<label for="employee_id_number">Employee ID Number <small>Required</small></label>
						<input id="employee_id_number" name="employee_id_number" type="text" value="<?= esc($employeeIdNumber) ?>" placeholder="Enter your employee ID number" maxlength="50" autocomplete="off" pattern="[A-Za-z0-9][A-Za-z0-9-]{2,49}" aria-describedby="employee-id-feedback" aria-invalid="<?= isset($fieldErrors['employee_id_number']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['employee_id_number']) ? 'class="is-invalid" data-server-error="1"' : '' ?> <?= $role === 'evaluator' ? 'required' : 'disabled' ?>>
						<p class="register-field-feedback <?= isset($fieldErrors['employee_id_number']) ? 'is-invalid' : '' ?>" id="employee-id-feedback" aria-live="polite"><?= esc($fieldErrors['employee_id_number'] ?? 'Use at least 3 letters, numbers, or hyphens.') ?></p>
					</div>

					<div id="group-name-field" <?= $role === 'student' ? '' : 'hidden' ?>>
						<label for="group_name">Group Name <small>Required</small></label>
						<input id="group_name" name="group_name" type="text" value="<?= esc($groupName) ?>" placeholder="Enter your group name" maxlength="200" autocomplete="off" aria-describedby="group-name-feedback" aria-invalid="<?= isset($fieldErrors['group_name']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['group_name']) ? 'class="is-invalid" data-server-error="1"' : '' ?> <?= $role === 'student' ? 'required' : 'disabled' ?>>
						<p class="register-field-feedback <?= isset($fieldErrors['group_name']) ? 'is-invalid' : '' ?>" id="group-name-feedback" aria-live="polite"><?= esc($fieldErrors['group_name'] ?? 'Enter the name your capstone group will use.') ?></p>
					</div>

					<label for="email">Email address <small>Required</small></label>
					<input id="email" name="email" type="email" value="<?= esc($email) ?>" autocomplete="email" aria-describedby="email-feedback" aria-invalid="<?= isset($fieldErrors['email']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['email']) ? 'class="is-invalid" data-server-error="1"' : '' ?> required>
					<p class="register-field-feedback <?= isset($fieldErrors['email']) ? 'is-invalid' : '' ?>" id="email-feedback" aria-live="polite"><?= esc($fieldErrors['email'] ?? 'Use your CSUCC institutional email (name@csucc.edu.ph).') ?></p>

					<label for="department">Department / Program</label>
					<input id="department" name="department" type="text" maxlength="100" value="<?= esc($department) ?>" aria-describedby="department-feedback" aria-invalid="<?= isset($fieldErrors['department']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['department']) ? 'class="is-invalid" data-server-error="1"' : '' ?>>
					<p class="register-field-feedback <?= isset($fieldErrors['department']) ? 'is-invalid' : '' ?>" id="department-feedback" aria-live="polite"><?= esc($fieldErrors['department'] ?? 'Optional; up to 100 characters.') ?></p>
				</div>

				<div class="register-column">
					<label for="role">Role <small>Required</small></label>
					<select id="role" name="role" aria-describedby="role-feedback" aria-invalid="<?= isset($fieldErrors['role']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['role']) ? 'class="is-invalid" data-server-error="1"' : '' ?> required>
						<option value="student" <?= $role === 'student' ? 'selected' : '' ?>>Student</option>
						<option value="evaluator" <?= $role === 'evaluator' ? 'selected' : '' ?>>Evaluators</option>
					</select>
					<p class="register-field-feedback <?= isset($fieldErrors['role']) ? 'is-invalid' : '' ?>" id="role-feedback" aria-live="polite" <?= isset($fieldErrors['role']) ? '' : 'hidden' ?>><?= esc($fieldErrors['role'] ?? 'Choose your account role.') ?></p>

					<label for="password">Password <small>Min 8 characters</small></label>
					<div class="password-field">
						<input id="password" name="password" type="password" autocomplete="new-password" aria-describedby="password-feedback" aria-invalid="<?= isset($fieldErrors['password']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['password']) ? 'class="is-invalid" data-server-error="1"' : '' ?> required>
						<button class="password-toggle" id="password-toggle" type="button" aria-label="Show passwords" aria-controls="password confirm_password" aria-pressed="false">Show</button>
					</div>
					<p class="register-field-feedback <?= isset($fieldErrors['password']) ? 'is-invalid' : '' ?>" id="password-feedback" aria-live="polite"><?= esc($fieldErrors['password'] ?? 'Use at least 8 characters.') ?></p>

					<label for="confirm_password">Confirm password <small>Required</small></label>
					<input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" aria-describedby="confirm-password-feedback" aria-invalid="<?= isset($fieldErrors['confirm_password']) ? 'true' : 'false' ?>" <?= isset($fieldErrors['confirm_password']) ? 'class="is-invalid" data-server-error="1"' : '' ?> required>
					<p class="register-field-feedback <?= isset($fieldErrors['confirm_password']) ? 'is-invalid' : '' ?>" id="confirm-password-feedback" aria-live="polite"><?= esc($fieldErrors['confirm_password'] ?? 'Enter the same password again to confirm.') ?></p>
				</div>

				<div class="register-actions">
					<button class="create-account-button" type="submit">Create Account</button>
					<a class="back-login-button" href="<?= $assetPrefix ?>index.php#login">Back to login</a>
				</div>
			</form>
		</section>
	</main>

	<script>
		(() => {
			const form = document.querySelector('.register-form');
			const role = document.getElementById('role');
			const studentId = document.getElementById('student_id_number');
			const employeeId = document.getElementById('employee_id_number');
			const studentIdentityField = document.getElementById('student-identity-field');
			const employeeIdentityField = document.getElementById('employee-identity-field');
			const groupNameField = document.getElementById('group-name-field');
			const groupName = document.getElementById('group_name');
			const email = document.getElementById('email');
			const department = document.getElementById('department');
			const password = document.getElementById('password');
			const confirmPassword = document.getElementById('confirm_password');
			const passwordToggle = document.getElementById('password-toggle');
			const firstInvalidField = <?= json_encode($firstInvalidField) ?>;
			const identityValues = {
				student_id_number: studentId.value,
				employee_id_number: employeeId.value,
			};
			let emailValue = email.value;
			let currentRole = role.value;
			let submitted = <?= $fieldErrors ? 'true' : 'false' ?>;
			let confirmAttempted = submitted;

			function setFeedback(input, message, valid, neutral = false) {
				const feedback = document.getElementById(input.getAttribute('aria-describedby'));
				if (!feedback) return valid;
				input.classList.remove('is-valid', 'is-invalid');
				feedback.classList.remove('is-valid', 'is-invalid');
				if (neutral) {
					input.setAttribute('aria-invalid', 'false');
					return true;
				}
				input.classList.add(valid ? 'is-valid' : 'is-invalid');
				input.setAttribute('aria-invalid', String(!valid));
				feedback.classList.add(valid ? 'is-valid' : 'is-invalid');
				feedback.textContent = message;
				return valid;
			}

			function activeIdentity() {
				return role.value === 'student' ? studentId : employeeId;
			}

			function validateIdentity(showError = submitted) {
				const input = activeIdentity();
				const value = identityValues[input.id].trim().toUpperCase();
				const label = role.value === 'student' ? 'Student ID Number' : 'Employee ID Number';
				const valid = /^[A-Z0-9][A-Z0-9-]{2,49}$/.test(value);
				if (!showError && value === '') return setFeedback(input, '', false, true);
				return setFeedback(input, valid ? label + ' format looks good.' : 'Enter at least 3 letters, numbers, or hyphens.', valid);
			}

			function validateGroupName(showError = submitted) {
				if (role.value !== 'student') return setFeedback(groupName, '', false, true);
				const value = groupName.value.trim();
				const valid = value !== '' && value.length <= 200;
				if (!showError && value === '') return setFeedback(groupName, '', false, true);
				return setFeedback(groupName, valid ? 'Group name is ready.' : 'Enter a group name (up to 200 characters).', valid);
			}

			function validateEmail(showError = submitted) {
				const value = emailValue.trim();
				const candidate = document.createElement('input');
				candidate.type = 'email';
				candidate.value = value;
				const validFormat = value !== '' && candidate.checkValidity();
				const institutional = validFormat && value.slice(value.lastIndexOf('@') + 1).toLowerCase() === 'csucc.edu.ph';
				if (!showError && value === '') return setFeedback(email, '', false, true);
				const message = !validFormat ? 'Enter a valid email address.' : (!institutional ? 'Only @csucc.edu.ph email addresses can register.' : 'This CSUCC email address is eligible to register.');
				return setFeedback(email, message, institutional);
			}

			function maskIdentity(value) {
				return value.length > 7 ? value.slice(0, 7) + '**' : value;
			}

			function maskEmail(value) {
				const at = value.lastIndexOf('@');
				if (at < 1 || value.slice(at + 1).toLowerCase() !== 'csucc.edu.ph') return value;
				const username = value.slice(0, at);
				if (username.length < 2) return value;
				const lastDot = username.lastIndexOf('.');
				const visibleLength = lastDot < 0 ? 1 : Math.min(username.length, lastDot + 2);
				return username.slice(0, visibleLength) + '****' + value.slice(at);
			}

			function maskIdentityOnBlur(input) {
				identityValues[input.id] = input.value.trim().toUpperCase();
				input.value = maskIdentity(identityValues[input.id]);
				input.dataset.masked = '1';
				if (!input.dataset.serverError) validateIdentity();
			}

			function maskEmailOnBlur() {
				emailValue = emailValue.trim();
				email.value = maskEmail(emailValue);
				email.dataset.masked = '1';
				if (!email.dataset.serverError) validateEmail();
			}

			function setRoleFields() {
				const studentSelected = role.value === 'student';
				studentIdentityField.hidden = !studentSelected;
				employeeIdentityField.hidden = studentSelected;
				studentId.disabled = !studentSelected;
				studentId.required = studentSelected;
				employeeId.disabled = studentSelected;
				employeeId.required = !studentSelected;
				groupNameField.hidden = !studentSelected;
				groupName.disabled = !studentSelected;
				groupName.required = studentSelected;
			}

			function validateDepartment() {
				const valid = department.value.length <= 100;
				if (!department.value) return setFeedback(department, 'Optional; up to 100 characters.', true);
				return setFeedback(department, valid ? 'Department / Program is ready.' : 'Department / Program must be 100 characters or fewer.', valid);
			}

			function validatePassword(showError = submitted) {
				const length = [...password.value].length;
				const valid = length >= 8;
				if (!showError && password.value === '') return setFeedback(password, '', false, true);
				return setFeedback(password, valid ? 'Password length is valid.' : 'Password must be at least 8 characters long.', valid);
			}

			function validateConfirmation(showError = confirmAttempted) {
				if (confirmPassword.value === '' && !showError) return setFeedback(confirmPassword, 'Enter the same password again to confirm.', false, true);
				const valid = confirmPassword.value !== '' && confirmPassword.value === password.value;
				const message = confirmPassword.value === '' ? 'Please confirm your password.' : (valid ? 'Passwords match.' : 'Passwords do not match.');
				return setFeedback(confirmPassword, message, valid);
			}

			[studentId, employeeId].forEach((input) => {
				input.addEventListener('input', () => {
					delete input.dataset.serverError;
					identityValues[input.id] = input.value;
					if (input === activeIdentity()) validateIdentity();
				});
			});

			[studentId, employeeId].forEach((input) => {
				input.addEventListener('focus', () => {
					if (input.dataset.masked) {
						input.value = identityValues[input.id];
						delete input.dataset.masked;
					}
				});
				input.addEventListener('blur', () => {
					if (input === activeIdentity()) maskIdentityOnBlur(input);
				});
			});

			role.addEventListener('change', () => {
				delete role.dataset.serverError;
				setFeedback(role, 'Choose your account role.', false, true);
				document.getElementById(role.getAttribute('aria-describedby')).textContent = 'Choose your account role.';
				document.getElementById(role.getAttribute('aria-describedby')).hidden = true;
				const previousIdentity = currentRole === 'student' ? studentId : employeeId;
				previousIdentity.value = '';
				identityValues[previousIdentity.id] = '';
				delete previousIdentity.dataset.masked;
				delete previousIdentity.dataset.serverError;
				setFeedback(previousIdentity, 'Use at least 3 letters, numbers, or hyphens.', false, true);
				document.getElementById(previousIdentity.getAttribute('aria-describedby')).textContent = 'Use at least 3 letters, numbers, or hyphens.';
				if (role.value === 'evaluator') {
					groupName.value = '';
					delete groupName.dataset.serverError;
					setFeedback(groupName, 'Enter the name your capstone group will use.', false, true);
					document.getElementById(groupName.getAttribute('aria-describedby')).textContent = 'Enter the name your capstone group will use.';
				}
				currentRole = role.value;
				setRoleFields();
				validateIdentity(false);
			});

			groupName.addEventListener('input', () => {
				delete groupName.dataset.serverError;
				validateGroupName();
			});
			groupName.addEventListener('blur', () => {
				if (groupName.dataset.serverError) return;
				groupName.value = groupName.value.trim();
				validateGroupName();
			});
			email.addEventListener('input', () => {
				delete email.dataset.serverError;
				delete email.dataset.masked;
				emailValue = email.value;
				validateEmail();
			});
			email.addEventListener('focus', () => {
				if (email.dataset.masked) {
					email.value = emailValue;
					delete email.dataset.masked;
				}
			});
			email.addEventListener('blur', () => {
				maskEmailOnBlur();
			});

			[department, password, confirmPassword].forEach((input) => {
				input.addEventListener('input', () => {
					delete input.dataset.serverError;
					if (input === department) validateDepartment();
					if (input === password) {
						validatePassword();
						if (confirmAttempted || confirmPassword.value !== '') validateConfirmation(true);
					}
					if (input === confirmPassword) validateConfirmation(true);
				});
			});
			department.addEventListener('blur', () => {
				if (department.dataset.serverError) return;
				validateDepartment();
			});

			passwordToggle.addEventListener('click', () => {
				const showPasswords = password.type === 'password';
				password.type = showPasswords ? 'text' : 'password';
				confirmPassword.type = showPasswords ? 'text' : 'password';
				passwordToggle.textContent = showPasswords ? 'Hide' : 'Show';
				passwordToggle.setAttribute('aria-label', showPasswords ? 'Hide passwords' : 'Show passwords');
				passwordToggle.setAttribute('aria-pressed', String(showPasswords));
			});

			form.addEventListener('submit', (event) => {
				submitted = true;
				confirmAttempted = true;
				const identity = activeIdentity();
				identityValues[identity.id] = identityValues[identity.id].trim().toUpperCase();
				identity.value = identityValues[identity.id];
				delete identity.dataset.masked;
				groupName.value = groupName.value.trim();
				emailValue = emailValue.trim();
				email.value = emailValue;
				delete email.dataset.masked;
				const valid = [
					validateIdentity(true),
					validateGroupName(true),
					validateEmail(true),
					validateDepartment(),
					validatePassword(true),
					validateConfirmation(true),
				].every(Boolean);
				if (!valid) {
					event.preventDefault();
					const firstInvalid = form.querySelector('[aria-invalid="true"]');
					firstInvalid?.focus();
				}
			});

			setRoleFields();
			[studentId, employeeId, groupName, email, department, password, confirmPassword].forEach((input) => {
				if (input.dataset.serverError) return;
				if (input.value !== '') {
					if (input === studentId || input === employeeId) {
						if (input === activeIdentity()) validateIdentity();
					}
					if (input === groupName) validateGroupName();
					if (input === email) validateEmail();
					if (input === department) validateDepartment();
					if (input === password) validatePassword();
					if (input === confirmPassword) validateConfirmation();
				}
			});
			if (emailValue !== '') maskEmailOnBlur();
			if (activeIdentity().value !== '') maskIdentityOnBlur(activeIdentity());
			if (firstInvalidField) document.getElementById(firstInvalidField)?.focus();

		})();
	</script>
</body>
</html>
