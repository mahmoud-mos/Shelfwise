/* ==========================================================================
   common.js - shared helpers, session state, API fetch, header, theme, glass
   --------------------------------------------------------------------------
   Load order:
     index.html : common.js -> script.js
     book.html  : common.js -> book.js
     auth.html  : validate.js -> common.js -> auth.js
   ========================================================================== */

"use strict";

/* ---------- 1. CONSTANTS AND STATE ---------- */

const THEME_KEY = "shelfwise-theme";
const LAST_TAB_KEY = "shelfwise-tab";

let currentUser = null;    // null (guest) or { id, username, email }
let libraryBooks = [];     // full book objects returned by GET api/library.php
let libraryIds = [];       // array of saved book ids for quick lookup
let toastTimer = null;

/* ---------- 2. URL AND FORMATTING HELPERS ---------- */

function bookUrl(id) {
  return "book.html?id=" + encodeURIComponent(id);
}

function listUrl(view, value, page) {
  let url = "index.html?view=" + encodeURIComponent(view);
  if (value) {
    url += "&value=" + encodeURIComponent(value);
  }
  if (page && page > 1) {
    url += "&page=" + encodeURIComponent(String(page));
  }
  return url;
}

function currentRelativePage() {
  const file = location.pathname.split("/").pop() || "index.html";
  if (file === "auth.html") {
    return "index.html";
  }
  return file + location.search;
}

function authUrl(mode, nextPage) {
  const safeMode = mode === "register" ? "register" : "login";
  const target = nextPage || currentRelativePage();
  return "auth.html?mode=" + safeMode + "&next=" + encodeURIComponent(target);
}

function formatPrice(price) {
  const num = Number(price);
  if (!Number.isFinite(num) || num <= 0) {
    return "N/A";
  }
  return "$" + num.toFixed(2);
}

function formatRating(rating, numRatings) {
  if (rating === null || rating === undefined || !Number.isFinite(Number(rating))) {
    return "Not rated";
  }
  const base = Number(rating).toFixed(2) + " / 5";
  const count = Number(numRatings);
  if (Number.isFinite(count) && count > 0) {
    return base + " (" + count.toLocaleString() + ")";
  }
  return base;
}

function isSafeHttpUrl(value) {
  if (typeof value !== "string" || value.trim() === "") {
    return false;
  }
  try {
    const parsed = new URL(value);
    return parsed.protocol === "https:" || parsed.protocol === "http:";
  } catch (error) {
    return false;
  }
}

/* ---------- 3. CENTRAL API FETCH HELPER ---------- */

async function apiFetch(url, options) {
  const opts = options || {};
  const headers = Object.assign({ "Accept": "application/json" }, opts.headers || {});
  const fetchConfig = {
    method: opts.method || "GET",
    credentials: "same-origin",
    headers: headers
  };

  if (opts.body !== undefined) {
    headers["Content-Type"] = "application/json";
    fetchConfig.body = JSON.stringify(opts.body);
  }

  let response;
  try {
    response = await fetch(url, fetchConfig);
  } catch (networkError) {
    return {
      ok: false,
      status: 0,
      data: null,
      error: {
        code: "network_error",
        message: "Could not reach the server. Open Shelfwise via XAMPP (http://localhost/shelfwise/), not Live Server."
      }
    };
  }

  let payload = null;
  try {
    payload = await response.json();
  } catch (parseError) {
    payload = null;
  }

  if (response.ok && payload && payload.ok === true) {
    return { ok: true, status: response.status, data: payload, error: null };
  }

  const errObj = (payload && payload.error) ? payload.error : {
    code: "server_error",
    message: "Unexpected server error (" + response.status + "). Make sure PHP and SQLite are running via XAMPP."
  };
  return { ok: false, status: response.status, data: payload, error: errObj };
}

/* ---------- 4. TOAST FEEDBACK ---------- */

function showToast(message, options) {
  const toast = document.getElementById("toast");
  if (!toast) {
    return;
  }
  const opts = options || {};
  clearTimeout(toastTimer);
  toast.textContent = "";
  toast.classList.toggle("error", Boolean(opts.isError));

  const span = document.createElement("span");
  span.textContent = message;
  toast.append(span);

  if (opts.linkText && opts.linkHref) {
    const link = document.createElement("a");
    link.className = "small toast-link";
    link.href = opts.linkHref;
    link.textContent = opts.linkText;
    toast.append(link);
  }

  toast.hidden = false;
  toastTimer = setTimeout(function () {
    toast.hidden = true;
  }, opts.duration || 4500);
}

/* ---------- 5. SESSION AND LIBRARY ---------- */

async function initSession() {
  const meResult = await apiFetch("api/me.php");
  if (meResult.ok) {
    currentUser = meResult.data.user;
  } else {
    currentUser = null;
    if (meResult.status === 0 || meResult.status >= 500) {
      showToast(meResult.error.message, { isError: true, duration: 7000 });
    }
  }

  if (currentUser !== null) {
    await loadLibrary();
  } else {
    libraryBooks = [];
    libraryIds = [];
  }

  updateAuthMenu();
  updateLibraryCount();
  return currentUser;
}

async function loadLibrary() {
  const result = await apiFetch("api/library.php");
  if (result.ok) {
    libraryBooks = Array.isArray(result.data.books) ? result.data.books : [];
    libraryIds = Array.isArray(result.data.ids) ? result.data.ids : [];
  } else if (result.status === 401) {
    currentUser = null;
    libraryBooks = [];
    libraryIds = [];
    updateAuthMenu();
  } else {
    showToast(result.error.message, { isError: true });
  }
  updateLibraryCount();
}

function isSaved(id) {
  return libraryIds.indexOf(id) !== -1;
}

function saveButtonText(id) {
  return isSaved(id) ? "Saved" : "+ Library";
}

// Saves or removes a book on the server.
// Returns { ok: true, saved: boolean } or { ok: false, needsLogin?: boolean, error?: object }.
async function toggleSaved(id) {
  if (currentUser === null) {
    showToast("Log in to save books to your library.", {
      linkText: "Log in",
      linkHref: authUrl("login")
    });
    return { ok: false, needsLogin: true };
  }

  const removing = isSaved(id);
  const result = await apiFetch("api/library.php", {
    method: removing ? "DELETE" : "POST",
    body: { book_id: id }
  });

  if (!result.ok) {
    if (result.status === 401) {
      currentUser = null;
      libraryBooks = [];
      libraryIds = [];
      updateAuthMenu();
      updateLibraryCount();
      showToast("Your session expired. Please log in again.", {
        isError: true,
        linkText: "Log in",
        linkHref: authUrl("login")
      });
      return { ok: false, needsLogin: true };
    }
    showToast(result.error.message, { isError: true });
    return { ok: false, error: result.error };
  }

  if (removing) {
    libraryIds = libraryIds.filter(function (savedId) {
      return savedId !== id;
    });
    libraryBooks = libraryBooks.filter(function (b) {
      return b.id !== id;
    });
  } else if (!isSaved(id)) {
    libraryIds.push(id);
  }

  updateLibraryCount();
  return { ok: true, saved: Boolean(result.data.saved) };
}

/* ---------- 6. BOOK COVER (REAL IMAGE + COLOR FALLBACK) ---------- */

function createCover(book, extraClass) {
  const coverColor = book.color || book.cover || "#3f7cac";
  const cover = document.createElement("a");
  cover.className = "cover" + (extraClass ? " " + extraClass : "");
  cover.href = bookUrl(book.id);
  cover.style.background = coverColor;
  cover.setAttribute("aria-label", "Open " + book.title + " by " + book.author);

  const title = document.createElement("b");
  title.className = "cover-title";
  title.setAttribute("aria-hidden", "true");
  title.textContent = book.title;

  const author = document.createElement("small");
  author.className = "cover-author";
  author.setAttribute("aria-hidden", "true");
  author.textContent = book.author;

  cover.append(title, author);

  if (isSafeHttpUrl(book.cover_img)) {
    const img = document.createElement("img");
    img.className = "cover-img";
    img.src = book.cover_img;
    img.alt = "";
    img.loading = "lazy";
    img.addEventListener("load", function () {
      cover.classList.add("has-img");
    });
    img.addEventListener("error", function () {
      img.remove();
    });
    cover.append(img);
  }

  return cover;
}

/* ---------- 7. HEADER, AUTH MENU AND TABS ---------- */

const backBtn = document.getElementById("backBtn");
const lens = document.getElementById("lens");
const browseTab = document.getElementById("browseTab");
const libraryTab = document.getElementById("libraryTab");
const askTab = document.getElementById("askTab");
const meBtn = document.getElementById("meBtn");
const menu = document.getElementById("menu");
const menuUser = document.getElementById("menuUser");
const menuText = document.getElementById("menuText");
const loginLink = document.getElementById("loginLink");
const registerLink = document.getElementById("registerLink");
const logoutBtn = document.getElementById("logoutBtn");
const darkBtn = document.getElementById("darkBtn");

function setupHeader(options) {
  backBtn.classList.toggle("hidden", !options.showBack);
  backBtn.addEventListener("click", goBack);

  let previousTab = "browse";
  try {
    previousTab = sessionStorage.getItem(LAST_TAB_KEY) || "browse";
  } catch (error) {
    // ignore storage errors
  }
  const targetTab = options.activeTab || previousTab;

  moveLens(previousTab);
  requestAnimationFrame(function () {
    requestAnimationFrame(function () {
      moveLens(targetTab);
    });
  });

  if (options.activeTab) {
    try {
      sessionStorage.setItem(LAST_TAB_KEY, options.activeTab);
    } catch (error) {
      // ignore storage errors
    }
  }

  browseTab.classList.toggle("active", options.activeTab === "browse");
  libraryTab.classList.toggle("active", options.activeTab === "library");
  if (askTab) {
    askTab.classList.toggle("active", options.activeTab === "ask");
  }
  if (options.activeTab === "browse") {
    browseTab.setAttribute("aria-current", "page");
  } else {
    browseTab.removeAttribute("aria-current");
  }
  if (options.activeTab === "library") {
    libraryTab.setAttribute("aria-current", "page");
  } else {
    libraryTab.removeAttribute("aria-current");
  }
  if (askTab) {
    if (options.activeTab === "ask") {
      askTab.setAttribute("aria-current", "page");
    } else {
      askTab.removeAttribute("aria-current");
    }
  }

  meBtn.addEventListener("click", function () {
    setMenuOpen(menu.hidden);
  });
  document.addEventListener("click", function (event) {
    if (!menu.hidden && !menu.contains(event.target) && event.target !== meBtn) {
      setMenuOpen(false);
    }
  });
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && !menu.hidden) {
      setMenuOpen(false);
      meBtn.focus();
    }
  });

  if (logoutBtn) {
    logoutBtn.addEventListener("click", handleLogout);
  }

  darkBtn.addEventListener("click", function () {
    applyTheme(!document.body.classList.contains("dark"), true);
  });

  updateAuthMenu();
  updateLibraryCount();
}

function updateAuthMenu() {
  if (!menuUser || !loginLink || !registerLink || !logoutBtn) {
    return;
  }
  if (currentUser !== null) {
    meBtn.textContent = currentUser.username.slice(0, 2).toUpperCase();
    meBtn.setAttribute("aria-label", "Open account menu for " + currentUser.username);
    menuUser.textContent = "Signed in as " + currentUser.username;
    menuUser.hidden = false;
    loginLink.hidden = true;
    registerLink.hidden = true;
    logoutBtn.hidden = false;
  } else {
    meBtn.textContent = "Me";
    meBtn.setAttribute("aria-label", "Open profile menu");
    menuUser.textContent = "";
    menuUser.hidden = true;
    loginLink.href = authUrl("login");
    registerLink.href = authUrl("register");
    loginLink.hidden = false;
    registerLink.hidden = false;
    logoutBtn.hidden = true;
  }
}

async function handleLogout() {
  logoutBtn.disabled = true;
  const result = await apiFetch("api/logout.php", { method: "POST" });
  logoutBtn.disabled = false;

  if (!result.ok) {
    showToast(result.error.message, { isError: true });
    return;
  }
  location.href = "index.html";
}

function moveLens(tabName) {
  if (askTab) {
    if (tabName === "library") {
      lens.style.transform = "translateX(100%)";
    } else if (tabName === "ask") {
      lens.style.transform = "translateX(200%)";
    } else {
      lens.style.transform = "translateX(0)";
    }
    return;
  }
  lens.style.transform = tabName === "library" ? "translateX(100%)" : "translateX(0)";
}

function setMenuOpen(open) {
  menu.hidden = !open;
  meBtn.setAttribute("aria-expanded", String(open));
}

function goBack() {
  let cameFromThisSite = false;
  try {
    cameFromThisSite = document.referrer !== "" && new URL(document.referrer).origin === location.origin;
  } catch (error) {
    // ignore bad referrer
  }
  if (cameFromThisSite && history.length > 1) {
    history.back();
  } else {
    location.href = "index.html";
  }
}

function updateLibraryCount() {
  if (currentUser !== null) {
    libraryTab.textContent = "Library (" + libraryIds.length + ")";
    if (menuText) {
      menuText.textContent = libraryIds.length + (libraryIds.length === 1 ? " book" : " books") + " in your library";
    }
  } else {
    libraryTab.textContent = "Library";
    if (menuText) {
      menuText.textContent = "Log in to save books and get recommendations.";
    }
  }
}

/* ---------- 8. DARK MODE ---------- */

function applyTheme(dark, remember) {
  document.body.classList.toggle("dark", dark);
  darkBtn.textContent = dark ? "Light mode" : "Dark mode";
  if (remember) {
    try {
      localStorage.setItem(THEME_KEY, dark ? "dark" : "light");
    } catch (error) {
      // ignore
    }
  }
}

function loadTheme() {
  let dark = window.matchMedia("(prefers-color-scheme: dark)").matches;
  try {
    const saved = localStorage.getItem(THEME_KEY);
    if (saved !== null) {
      dark = saved === "dark";
    }
  } catch (error) {
    // ignore
  }
  applyTheme(dark, false);
}

/* ---------- 9. LIQUID GLASS MOUSE LIGHT ---------- */

document.addEventListener("pointermove", function (event) {
  if (event.pointerType !== "mouse") {
    return;
  }
  const glass = event.target.closest(".glass");
  if (glass !== null) {
    const box = glass.getBoundingClientRect();
    glass.style.setProperty("--mx", (event.clientX - box.left) + "px");
    glass.style.setProperty("--my", (event.clientY - box.top) + "px");
  }
});

/* ---------- INIT THEME ---------- */
loadTheme();
