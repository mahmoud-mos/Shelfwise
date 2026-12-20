/* ==========================================================================
   script.js - Browse, filter, search, pagination, Library, Recommendations
   --------------------------------------------------------------------------
   Views controlled by URL query parameters:
     index.html                              -> all books (page 1)
     index.html?view=genre&value=Fantasy     -> books by genre
     index.html?view=author&value=...        -> books by author
     index.html?view=series&value=...        -> books by series
     index.html?view=search&value=...        -> search results
     index.html?view=library                 -> logged-in user's library
     index.html?view=recommend               -> ML recommendations
   ========================================================================== */

"use strict";

const BOOKS_PER_PAGE = 12;
const MAX_SUGGESTIONS = 12;

const booksDiv = document.getElementById("books");
const pageTitle = document.getElementById("pageTitle");
const cardTemplate = document.getElementById("cardTemplate");
const genreFilter = document.getElementById("genreFilter");
const genreSelect = document.getElementById("genreSelect");
const paginationNav = document.getElementById("pagination");
const searchWrap = document.getElementById("searchWrap");
const searchBox = document.getElementById("searchBox");
const searchInput = document.getElementById("searchInput");
const searchResults = document.getElementById("searchResults");
const recBtn = document.getElementById("recBtn");

/* ---------- 1. URL PARAMETERS ---------- */

const params = new URLSearchParams(location.search);
let viewName = params.get("view") || "browse";
const viewValue = (params.get("value") || "").trim();
const rawPage = parseInt(params.get("page") || "1", 10);
const currentPage = Number.isInteger(rawPage) && rawPage >= 1 ? rawPage : 1;

if (["browse", "library", "genre", "author", "series", "search", "recommend"].indexOf(viewName) === -1) {
  viewName = "browse";
}
if ((viewName === "genre" || viewName === "author" || viewName === "series" || viewName === "search") && viewValue === "") {
  viewName = "browse";
}

let baseTitle = "Shelfwise";
let currentEmptyMessage = "There are no books to show.";
let facetsPromise = null;
let facetsCache = null;

/* ---------- 2. FETCHING FACETS (GENRES, AUTHORS, SERIES) ---------- */

function fetchFacetsOnce() {
  if (facetsCache !== null) {
    return Promise.resolve(facetsCache);
  }
  if (facetsPromise === null) {
    facetsPromise = apiFetch("api/facets.php").then(function (result) {
      if (result.ok) {
        facetsCache = {
          genres: Array.isArray(result.data.genres) ? result.data.genres : [],
          authors: Array.isArray(result.data.authors) ? result.data.authors : [],
          series: Array.isArray(result.data.series) ? result.data.series : []
        };
      } else {
        facetsPromise = null;
      }
      return facetsCache;
    });
  }
  return facetsPromise;
}

async function populateGenreDropdown() {
  if (viewName !== "browse" && viewName !== "genre") {
    genreFilter.hidden = true;
    return;
  }
  const facets = await fetchFacetsOnce();
  if (!facets || facets.genres.length === 0) {
    return;
  }

  genreSelect.textContent = "";
  const allOption = document.createElement("option");
  allOption.value = "";
  allOption.textContent = "All genres";
  genreSelect.append(allOption);

  facets.genres.forEach(function (genre) {
    const opt = document.createElement("option");
    opt.value = genre;
    opt.textContent = genre;
    if (viewName === "genre" && viewValue === genre) {
      opt.selected = true;
    }
    genreSelect.append(opt);
  });

  genreFilter.hidden = false;
}

genreSelect.addEventListener("change", function () {
  const chosen = genreSelect.value;
  location.href = chosen === "" ? "index.html" : listUrl("genre", chosen);
});

/* ---------- 3. BUILDING THE CURRENT VIEW FROM PHP ---------- */

async function loadViewData() {
  if (viewName === "library") {
    if (currentUser === null) {
      return {
        title: "Your library",
        list: [],
        total: 0,
        totalPages: 1,
        emptyMessage: "Log in to see and manage your saved library.",
        needsLogin: true,
        reasons: {}
      };
    }
    return {
      title: "Your library",
      list: libraryBooks,
      total: libraryBooks.length,
      totalPages: 1,
      emptyMessage: "Your library is empty. Save some books from Browse.",
      needsLogin: false,
      reasons: {}
    };
  }

  if (viewName === "recommend") {
    if (currentUser === null) {
      return {
        title: "Recommended for you",
        list: [],
        total: 0,
        totalPages: 1,
        emptyMessage: "Log in and save a few books to get personalized recommendations.",
        needsLogin: true,
        reasons: {}
      };
    }

    const result = await apiFetch("api/recommend.php?limit=12");
    if (!result.ok) {
      if (result.status === 401) {
        return {
          title: "Recommended for you",
          list: [],
          total: 0,
          totalPages: 1,
          emptyMessage: "Please log in to see your recommendations.",
          needsLogin: true,
          reasons: {}
        };
      }
      return {
        title: "Recommended for you",
        list: [],
        total: 0,
        totalPages: 1,
        emptyMessage: result.error.message,
        needsLogin: false,
        reasons: {}
      };
    }

    const recList = Array.isArray(result.data.books) ? result.data.books : [];
    const reasons = {};
    recList.forEach(function (book) {
      if (book.reason) {
        reasons[book.id] = book.reason;
      }
    });

    return {
      title: "Recommended for you",
      list: recList,
      total: recList.length,
      totalPages: 1,
      emptyMessage: result.data.saved_count === 0
        ? "Save a few books to your library first, then we can recommend similar ones."
        : "No new recommendations found yet. Try saving another book from Browse.",
      needsLogin: false,
      reasons: reasons
    };
  }

  // Catalogue views served by api/books.php
  const query = new URLSearchParams();
  query.set("page", String(currentPage));
  query.set("per_page", String(BOOKS_PER_PAGE));

  let heading = "All books";
  let emptyText = "There are no books yet.";

  if (viewName === "genre") {
    query.set("genre", viewValue);
    heading = viewValue;
    emptyText = 'No books found for genre "' + viewValue + '".';
  } else if (viewName === "author") {
    query.set("author", viewValue);
    heading = viewValue;
    emptyText = 'No books found by "' + viewValue + '".';
  } else if (viewName === "series") {
    query.set("series", viewValue);
    heading = viewValue;
    emptyText = 'No books found in series "' + viewValue + '".';
  } else if (viewName === "search") {
    query.set("q", viewValue);
    heading = 'Results for "' + viewValue + '"';
    emptyText = 'No books matched "' + viewValue + '". Try another title, author, or genre.';
    searchInput.value = viewValue;
  }

  const result = await apiFetch("api/books.php?" + query.toString());
  if (!result.ok) {
    return {
      title: heading,
      list: [],
      total: 0,
      totalPages: 1,
      emptyMessage: result.error.message,
      needsLogin: false,
      reasons: {}
    };
  }

  const list = Array.isArray(result.data.books) ? result.data.books : [];
  const total = Number(result.data.total) || 0;
  const totalPages = Number(result.data.total_pages) || 0;
  if (total > 0 && currentPage > totalPages) {
    emptyText = "There are no books on page " + currentPage + ".";
  }

  return {
    title: heading,
    list: list,
    total: total,
    totalPages: totalPages,
    emptyMessage: emptyText,
    needsLogin: false,
    reasons: {}
  };
}

/* ---------- 4. RENDERING CARDS AND PAGINATION ---------- */

function updateTitle(count) {
  pageTitle.textContent = baseTitle + " (" + count + ")";
  document.title = baseTitle + " - Shelfwise";
}

function showLoading() {
  booksDiv.textContent = "";
  const note = document.createElement("p");
  note.className = "empty glass loading";
  note.textContent = "Loading books...";
  booksDiv.append(note);
}

function showEmpty(message, includeLoginButton) {
  const box = document.createElement("div");
  box.className = "empty glass";

  const text = document.createElement("p");
  text.textContent = message;
  box.append(text);

  if (includeLoginButton) {
    const actions = document.createElement("div");
    actions.className = "empty-actions";

    const loginBtn = document.createElement("a");
    loginBtn.className = "small saved";
    loginBtn.href = authUrl("login");
    loginBtn.textContent = "Log in";

    const regBtn = document.createElement("a");
    regBtn.className = "small";
    regBtn.href = authUrl("register");
    regBtn.textContent = "Create account";

    actions.append(loginBtn, regBtn);
    box.append(actions);
  }

  booksDiv.append(box);
}

function makeCard(book, position, reason) {
  const card = cardTemplate.content.firstElementChild.cloneNode(true);
  const coverColor = book.color || book.cover || "#3f7cac";
  card.dataset.id = book.id;
  card.style.setProperty("--book-color", coverColor);
  card.style.animationDelay = Math.min(position * 0.04, 0.35) + "s";

  card.addEventListener("animationend", function (event) {
    if (event.target === card) {
      card.style.animationDelay = "";
    }
  });

  card.prepend(createCover(book));

  const titleLink = card.querySelector(".title-link");
  titleLink.textContent = book.title;
  titleLink.href = bookUrl(book.id);

  const authorLink = card.querySelector(".author-link");
  authorLink.textContent = book.author;
  authorLink.href = listUrl("author", book.author);

  const genreLink = card.querySelector(".genre-link");
  genreLink.textContent = book.genre;
  genreLink.href = listUrl("genre", book.genre);

  card.querySelector(".price").textContent = formatPrice(book.price);
  card.querySelector(".pages").textContent = book.pages > 0 ? "\u00B7 " + book.pages + " pages" : "";

  if (viewName === "library") {
    card.querySelector(".facts").hidden = true;
  }

  if (reason) {
    const reasonText = card.querySelector(".reason");
    reasonText.textContent = reason;
    reasonText.hidden = false;
  }

  const saveBtn = card.querySelector(".save-btn");
  if (viewName === "library") {
    saveBtn.textContent = "Remove";
  } else {
    saveBtn.textContent = saveButtonText(book.id);
    saveBtn.classList.toggle("saved", isSaved(book.id));
  }

  card.querySelector(".info-description").textContent = book.description || "No description available.";
  card.querySelector(".stat-genre").textContent = book.genre;
  card.querySelector(".stat-rating").textContent = formatRating(book.rating, book.num_ratings);
  card.querySelector(".stat-pages").textContent = book.pages > 0 ? String(book.pages) : "N/A";
  card.querySelector(".stat-price").textContent = formatPrice(book.price);

  const statSeries = card.querySelector(".stat-series");
  if (book.series && book.series !== "") {
    const seriesLink = document.createElement("a");
    seriesLink.className = "link";
    seriesLink.href = listUrl("series", book.series);
    seriesLink.textContent = book.series;
    statSeries.append(seriesLink);
  } else {
    statSeries.textContent = "Standalone";
  }

  card.querySelector(".open-book").href = bookUrl(book.id);
  return card;
}

function renderPagination(totalPages) {
  paginationNav.textContent = "";
  if (totalPages <= 1 || viewName === "library" || viewName === "recommend") {
    paginationNav.hidden = true;
    return;
  }

  const prevLink = document.createElement("a");
  prevLink.className = "small page-btn";
  prevLink.textContent = "Previous";
  if (currentPage > 1) {
    prevLink.href = listUrl(viewName, viewValue, currentPage - 1);
  } else {
    prevLink.classList.add("disabled");
    prevLink.setAttribute("aria-disabled", "true");
  }

  const info = document.createElement("span");
  info.className = "page-info";
  info.textContent = "Page " + currentPage + " of " + totalPages;

  const nextLink = document.createElement("a");
  nextLink.className = "small page-btn";
  nextLink.textContent = "Next";
  if (currentPage < totalPages) {
    nextLink.href = listUrl(viewName, viewValue, currentPage + 1);
  } else {
    nextLink.classList.add("disabled");
    nextLink.setAttribute("aria-disabled", "true");
  }

  paginationNav.append(prevLink, info, nextLink);
  paginationNav.hidden = false;
}

async function showPage() {
  const onLibrary = viewName === "library";
  searchBox.hidden = onLibrary;
  recBtn.hidden = !onLibrary || currentUser === null;

  let activeTab = null;
  if (viewName === "browse") {
    activeTab = "browse";
  } else if (onLibrary) {
    activeTab = "library";
  }
  setupHeader({ activeTab: activeTab, showBack: viewName !== "browse" });

  showLoading();
  await initSession();
  recBtn.hidden = !onLibrary || currentUser === null;

  const view = await loadViewData();
  baseTitle = view.title;
  currentEmptyMessage = view.emptyMessage;
  booksDiv.textContent = "";
  updateTitle(view.total);

  if (view.list.length === 0) {
    showEmpty(view.emptyMessage, view.needsLogin);
  } else {
    view.list.forEach(function (book, position) {
      booksDiv.append(makeCard(book, position, view.reasons[book.id]));
    });
  }

  renderPagination(view.totalPages);
  populateGenreDropdown();
}

/* ---------- 5. SAVE AND INFO BUTTON HANDLERS ---------- */

booksDiv.addEventListener("click", function (event) {
  const button = event.target.closest("button");
  if (button === null) {
    return;
  }
  const card = button.closest(".card");
  if (card === null) {
    return;
  }

  if (button.classList.contains("save-btn")) {
    handleSave(card, button);
  } else if (button.classList.contains("info-btn")) {
    toggleInfo(card, button);
  }
});

async function handleSave(card, button) {
  button.disabled = true;
  const result = await toggleSaved(card.dataset.id);
  button.disabled = false;

  if (!result.ok) {
    return;
  }

  if (viewName === "library") {
    card.remove();
    const left = booksDiv.querySelectorAll(".card").length;
    updateTitle(left);
    if (left === 0) {
      showEmpty(currentEmptyMessage, false);
    }
  } else {
    button.textContent = saveButtonText(card.dataset.id);
    button.classList.toggle("saved", result.saved);
    showToast(result.saved ? "Saved to your library." : "Removed from your library.");
  }
}

function toggleInfo(card, button) {
  const info = card.querySelector(".info");
  const opening = info.hidden;

  info.hidden = !opening;
  card.classList.toggle("expanded", opening);
  card.classList.toggle("glass", opening);
  button.setAttribute("aria-expanded", String(opening));
  button.textContent = opening ? "Close" : "Info";

  if (opening) {
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    requestAnimationFrame(function () {
      card.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "nearest" });
    });
  }
}

/* ---------- 6. LIVE SEARCH SUGGESTIONS (FROM api/facets.php) ---------- */

function makeSuggestion(label, url) {
  const link = document.createElement("a");
  link.className = "result";
  link.href = url;
  link.textContent = label;
  return link;
}

async function showSuggestions() {
  const text = searchInput.value.trim().toLowerCase();
  if (text === "") {
    searchResults.hidden = true;
    return;
  }

  const facets = await fetchFacetsOnce();
  if (searchInput.value.trim().toLowerCase() !== text) {
    return; // user typed something newer
  }

  searchResults.textContent = "";
  let count = 0;

  // Always offer full keyword search across titles and descriptions first
  searchResults.append(makeSuggestion('Search books for "' + searchInput.value.trim() + '"', listUrl("search", searchInput.value.trim())));
  count += 1;

  if (facets) {
    const groups = [
      { label: "Genre: ", view: "genre", items: facets.genres },
      { label: "Author: ", view: "author", items: facets.authors },
      { label: "Series: ", view: "series", items: facets.series }
    ];

    groups.forEach(function (group) {
      for (let i = 0; i < group.items.length && count < MAX_SUGGESTIONS; i += 1) {
        const value = group.items[i];
        if (value.toLowerCase().indexOf(text) !== -1) {
          searchResults.append(makeSuggestion(group.label + value, listUrl(group.view, value)));
          count += 1;
        }
      }
    });
  }

  searchResults.hidden = false;
}

searchInput.addEventListener("input", showSuggestions);

searchBox.addEventListener("submit", function (event) {
  event.preventDefault();
  const text = searchInput.value.trim();
  if (text !== "") {
    location.href = listUrl("search", text);
  }
});

searchInput.addEventListener("keydown", function (event) {
  if (event.key === "ArrowDown") {
    const first = searchResults.querySelector("a.result");
    if (first !== null && !searchResults.hidden) {
      event.preventDefault();
      first.focus();
    }
  }
});

searchResults.addEventListener("keydown", function (event) {
  const items = Array.from(searchResults.querySelectorAll("a.result"));
  const position = items.indexOf(document.activeElement);

  if (event.key === "ArrowDown" && position < items.length - 1) {
    event.preventDefault();
    items[position + 1].focus();
  } else if (event.key === "ArrowUp") {
    event.preventDefault();
    if (position > 0) {
      items[position - 1].focus();
    } else {
      searchInput.focus();
    }
  } else if (event.key === "Escape") {
    searchResults.hidden = true;
    searchInput.focus();
  }
});

document.addEventListener("click", function (event) {
  if (!searchWrap.contains(event.target)) {
    searchResults.hidden = true;
  }
});

/* ---------- 7. START ---------- */
showPage();
