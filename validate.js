/* ==========================================================================
   validate.js - client-side RegExp validation (mirrors includes/validate.php)
   --------------------------------------------------------------------------
   Friendly checks in the browser before fetch() sends data.
   The server (includes/validate.php) still validates everything again.
   ========================================================================== */

"use strict";

// Patterns match includes/validate.php exactly
const USERNAME_REGEX = /^[A-Za-z0-9_]{3,20}$/;
const EMAIL_REGEX = /^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/;
const EMAIL_MAX_LENGTH = 254;
const PASSWORD_MIN_LENGTH = 8;
const PASSWORD_MAX_LENGTH = 72; // bcrypt reads at most 72 UTF-8 bytes

// Counts UTF-8 bytes so multi-byte characters match PHP strlen()
function utf8ByteLength(text) {
  if (typeof TextEncoder !== "undefined") {
    return new TextEncoder().encode(text).length;
  }
  return text.length;
}

function validateUsername(value) {
  const trimmed = String(value || "").trim();
  if (trimmed === "") {
    return "Username is required.";
  }
  if (!USERNAME_REGEX.test(trimmed)) {
    return "Username must be 3-20 characters: letters, numbers and underscores only.";
  }
  return null;
}

function validateEmail(value) {
  const trimmed = String(value || "").trim();
  if (trimmed === "") {
    return "Email is required.";
  }
  if (trimmed.length > EMAIL_MAX_LENGTH || !EMAIL_REGEX.test(trimmed)) {
    return "Enter a valid email address, like name@example.com.";
  }
  return null;
}

function validatePassword(value) {
  const raw = String(value || "");
  if (raw === "") {
    return "Password is required.";
  }
  const bytes = utf8ByteLength(raw);
  if (bytes < PASSWORD_MIN_LENGTH) {
    return "Password must be at least " + PASSWORD_MIN_LENGTH + " characters.";
  }
  if (bytes > PASSWORD_MAX_LENGTH) {
    return "Password must be at most " + PASSWORD_MAX_LENGTH + " characters.";
  }
  if (!/[A-Za-z]/.test(raw) || !/[0-9]/.test(raw)) {
    return "Password must contain at least one letter and one number.";
  }
  return null;
}

function validateConfirmPassword(password, confirm) {
  const rawConfirm = String(confirm || "");
  if (rawConfirm === "") {
    return "Please confirm your password.";
  }
  if (rawConfirm !== String(password || "")) {
    return "Passwords do not match.";
  }
  return null;
}

function validateRegisterForm(values) {
  const errors = {};
  const usernameErr = validateUsername(values.username);
  const emailErr = validateEmail(values.email);
  const passwordErr = validatePassword(values.password);
  const confirmErr = validateConfirmPassword(values.password, values.confirm);

  if (usernameErr) {
    errors.username = usernameErr;
  }
  if (emailErr) {
    errors.email = emailErr;
  }
  if (passwordErr) {
    errors.password = passwordErr;
  }
  if (confirmErr) {
    errors.confirm = confirmErr;
  }
  return errors;
}

function validateLoginForm(values) {
  const errors = {};
  const identifier = String(values.identifier || "").trim();
  const password = String(values.password || "");

  if (identifier === "" || identifier.length > EMAIL_MAX_LENGTH) {
    errors.identifier = "Enter your username or email.";
  }
  if (password === "" || password.length > 1024) {
    errors.password = "Enter your password.";
  }
  return errors;
}
