/* ==========================================================================
   auth.js - Login and Registration page controller
   ========================================================================== */

"use strict";

const params = new URLSearchParams(location.search);
const initialMode = params.get("mode") === "register" ? "register" : "login";
const rawNext = params.get("next") || "index.html";

// Restrict redirect targets to local Shelfwise pages (blocks open redirects)
const safeNextUrl = /^(index\.html|book\.html)(\?.*)?$/.test(rawNext) ? rawNext : "index.html";

const authLens = document.getElementById("authLens");
const loginModeTab = document.getElementById("loginModeTab");
const registerModeTab = document.getElementById("registerModeTab");
const authHeading = document.getElementById("authHeading");
const authSubtitle = document.getElementById("authSubtitle");

const loginForm = document.getElementById("loginForm");
const loginIdentifier = document.getElementById("loginIdentifier");
const loginPassword = document.getElementById("loginPassword");
const loginFormError = document.getElementById("loginFormError");
const loginSubmitBtn = document.getElementById("loginSubmitBtn");

const registerForm = document.getElementById("registerForm");
const regUsername = document.getElementById("regUsername");
const regEmail = document.getElementById("regEmail");
const regPassword = document.getElementById("regPassword");
const regConfirm = document.getElementById("regConfirm");
const registerFormError = document.getElementById("registerFormError");
const registerSubmitBtn = document.getElementById("registerSubmitBtn");

function setMode(mode) {
  const isRegister = mode === "register";
  loginForm.hidden = isRegister;
  registerForm.hidden = !isRegister;

  loginModeTab.classList.toggle("active", !isRegister);
  registerModeTab.classList.toggle("active", isRegister);
  loginModeTab.setAttribute("aria-selected", String(!isRegister));
  registerModeTab.setAttribute("aria-selected", String(isRegister));

  authLens.style.transform = isRegister ? "translateX(100%)" : "translateX(0)";
  authHeading.textContent = isRegister ? "Create your account" : "Welcome back";
  authSubtitle.textContent = isRegister
    ? "Save books from the catalog and unlock personalized recommendations."
    : "Log in to access your saved library and recommendations.";
  document.title = (isRegister ? "Register" : "Log in") + " - Shelfwise";
}

function setFieldError(inputId, errorId, message) {
  const input = document.getElementById(inputId);
  const errorEl = document.getElementById(errorId);
  if (message) {
    input.classList.add("invalid");
    input.setAttribute("aria-invalid", "true");
    errorEl.textContent = message;
    errorEl.hidden = false;
  } else {
    input.classList.remove("invalid");
    input.removeAttribute("aria-invalid");
    errorEl.textContent = "";
    errorEl.hidden = true;
  }
}

function setBannerError(bannerEl, message) {
  if (message) {
    bannerEl.textContent = message;
    bannerEl.hidden = false;
  } else {
    bannerEl.textContent = "";
    bannerEl.hidden = true;
  }
}

function clearFormErrors(fieldMap, bannerEl) {
  Object.keys(fieldMap).forEach(function (key) {
    setFieldError(fieldMap[key].inputId, fieldMap[key].errorId, null);
  });
  setBannerError(bannerEl, null);
}

function showErrors(fieldMap, errors, bannerEl, fallbackMessage) {
  clearFormErrors(fieldMap, bannerEl);
  let shownFieldError = false;
  Object.keys(errors || {}).forEach(function (key) {
    if (fieldMap[key]) {
      setFieldError(fieldMap[key].inputId, fieldMap[key].errorId, errors[key]);
      shownFieldError = true;
    }
  });
  if (!shownFieldError && fallbackMessage) {
    setBannerError(bannerEl, fallbackMessage);
  }
}

const LOGIN_FIELDS = {
  identifier: { inputId: "loginIdentifier", errorId: "loginIdentifierError" },
  password: { inputId: "loginPassword", errorId: "loginPasswordError" }
};

const REGISTER_FIELDS = {
  username: { inputId: "regUsername", errorId: "regUsernameError" },
  email: { inputId: "regEmail", errorId: "regEmailError" },
  password: { inputId: "regPassword", errorId: "regPasswordError" },
  confirm: { inputId: "regConfirm", errorId: "regConfirmError" }
};

/* ---------- LIVE VALIDATION ON BLUR ---------- */

regUsername.addEventListener("blur", function () {
  setFieldError("regUsername", "regUsernameError", validateUsername(regUsername.value));
});
regEmail.addEventListener("blur", function () {
  setFieldError("regEmail", "regEmailError", validateEmail(regEmail.value));
});
regPassword.addEventListener("blur", function () {
  setFieldError("regPassword", "regPasswordError", validatePassword(regPassword.value));
});
regConfirm.addEventListener("blur", function () {
  setFieldError("regConfirm", "regConfirmError", validateConfirmPassword(regPassword.value, regConfirm.value));
});

loginIdentifier.addEventListener("input", function () {
  if (loginIdentifier.classList.contains("invalid")) {
    setFieldError("loginIdentifier", "loginIdentifierError", null);
  }
});
loginPassword.addEventListener("input", function () {
  if (loginPassword.classList.contains("invalid")) {
    setFieldError("loginPassword", "loginPasswordError", null);
  }
});

/* ---------- SUBMIT HANDLERS ---------- */

loginForm.addEventListener("submit", async function (event) {
  event.preventDefault();
  const values = {
    identifier: loginIdentifier.value,
    password: loginPassword.value
  };

  const clientErrors = validateLoginForm(values);
  if (Object.keys(clientErrors).length > 0) {
    showErrors(LOGIN_FIELDS, clientErrors, loginFormError, null);
    return;
  }

  clearFormErrors(LOGIN_FIELDS, loginFormError);
  loginSubmitBtn.disabled = true;
  loginSubmitBtn.textContent = "Logging in...";

  const result = await apiFetch("api/login.php", {
    method: "POST",
    body: {
      identifier: values.identifier.trim(),
      password: values.password
    }
  });

  loginSubmitBtn.disabled = false;
  loginSubmitBtn.textContent = "Log in";

  if (!result.ok) {
    showErrors(LOGIN_FIELDS, result.error.fields, loginFormError, result.error.message);
    return;
  }

  location.href = safeNextUrl;
});

registerForm.addEventListener("submit", async function (event) {
  event.preventDefault();
  const values = {
    username: regUsername.value,
    email: regEmail.value,
    password: regPassword.value,
    confirm: regConfirm.value
  };

  const clientErrors = validateRegisterForm(values);
  if (Object.keys(clientErrors).length > 0) {
    showErrors(REGISTER_FIELDS, clientErrors, registerFormError, null);
    return;
  }

  clearFormErrors(REGISTER_FIELDS, registerFormError);
  registerSubmitBtn.disabled = true;
  registerSubmitBtn.textContent = "Creating account...";

  const result = await apiFetch("api/register.php", {
    method: "POST",
    body: {
      username: values.username.trim(),
      email: values.email.trim(),
      password: values.password
    }
  });

  registerSubmitBtn.disabled = false;
  registerSubmitBtn.textContent = "Create account";

  if (!result.ok) {
    showErrors(REGISTER_FIELDS, result.error.fields, registerFormError, result.error.message);
    return;
  }

  location.href = safeNextUrl;
});

/* ---------- TAB SWITCHING & START ---------- */

loginModeTab.addEventListener("click", function () {
  setMode("login");
});
registerModeTab.addEventListener("click", function () {
  setMode("register");
});

async function initAuthPage() {
  setupHeader({ activeTab: null, showBack: true });
  setMode(initialMode);
  await initSession();
  if (currentUser !== null) {
    location.href = safeNextUrl;
  }
}

initAuthPage();
