/* ==========================================================================
   book.js - single book details page powered by api/book.php & api/books.php
   ========================================================================== */

"use strict";

const bookLoading = document.getElementById("bookLoading");
const bookShowcase = document.getElementById("bookShowcase");
const bookDetails = document.getElementById("bookDetails");
const notFound = document.getElementById("notFound");
const bookSaveBtn = document.getElementById("saveBtn");
const related = document.getElementById("related");
const relatedBooks = document.getElementById("relatedBooks");

const bookId = (new URLSearchParams(location.search).get("id") || "").trim();

function setText(elementId, text) {
  document.getElementById(elementId).textContent = text;
}

function setListLink(elementId, view, value) {
  const link = document.getElementById(elementId);
  link.textContent = value;
  link.href = listUrl(view, value);
}

function showBook(book) {
  document.title = book.title + " - Shelfwise";

  const bigCover = createCover(book, "cover-large");
  bigCover.removeAttribute("href");
  bigCover.setAttribute("role", "img");
  bigCover.setAttribute("aria-label", "Cover of " + book.title);
  bookShowcase.textContent = "";
  bookShowcase.append(bigCover);
  bookShowcase.style.setProperty("--book-color", book.color || book.cover || "#3f7cac");
  bookShowcase.hidden = false;

  setText("bookTitle", book.title);
  setListLink("bookAuthor", "author", book.author);
  setListLink("bookGenre", "genre", book.genre);
  setText("bookDescription", book.description || "No description available.");

  if (book.series && book.series !== "") {
    const seriesTag = document.getElementById("bookSeries");
    seriesTag.textContent = "Series: " + book.series;
    seriesTag.href = listUrl("series", book.series);
    seriesTag.hidden = false;
  }

  if (book.rating !== null && book.rating !== undefined) {
    const ratingBadge = document.getElementById("bookRating");
    ratingBadge.textContent = formatRating(book.rating, book.num_ratings);
    ratingBadge.hidden = false;
  }

  setText("statAuthor", book.author);
  setText("statGenre", book.genre);
  setText("statSeries", book.series && book.series !== "" ? book.series : "Standalone");
  setText("statRating", formatRating(book.rating, book.num_ratings));
  setText("statPages", book.pages > 0 ? String(book.pages) : "N/A");
  setText("statPrice", formatPrice(book.price));

  bookSaveBtn.textContent = saveButtonText(book.id);
  bookSaveBtn.classList.toggle("saved", isSaved(book.id));
  bookSaveBtn.addEventListener("click", async function () {
    bookSaveBtn.disabled = true;
    const result = await toggleSaved(book.id);
    bookSaveBtn.disabled = false;
    if (!result.ok) {
      return;
    }
    bookSaveBtn.textContent = saveButtonText(book.id);
    bookSaveBtn.classList.toggle("saved", result.saved);
    showToast(result.saved ? "Saved to your library." : "Removed from your library.");
  });

  bookDetails.hidden = false;
  showRelated(book);
}

async function fetchBooksByFilter(key, value) {
  const query = new URLSearchParams();
  query.set(key, value);
  query.set("per_page", "8");
  const result = await apiFetch("api/books.php?" + query.toString());
  return result.ok && Array.isArray(result.data.books) ? result.data.books : [];
}

// Mirrors the Phase 1 scoring across the full SQLite catalogue
async function showRelated(book) {
  const requests = [
    fetchBooksByFilter("author", book.author),
    fetchBooksByFilter("genre", book.genre)
  ];
  if (book.series && book.series !== "") {
    requests.push(fetchBooksByFilter("series", book.series));
  }

  const results = await Promise.all(requests);
  const byId = new Map();

  results.forEach(function (list) {
    list.forEach(function (candidate) {
      if (candidate.id === book.id || byId.has(candidate.id)) {
        return;
      }
      let score = 0;
      if (book.series && book.series !== "" && candidate.series === book.series) {
        score += 3;
      }
      if (candidate.author === book.author) {
        score += 2;
      }
      if (candidate.genre === book.genre) {
        score += 1;
      }
      if (score > 0) {
        byId.set(candidate.id, { book: candidate, score: score });
      }
    });
  });

  const ranked = Array.from(byId.values()).sort(function (a, b) {
    return b.score - a.score || a.book.title.localeCompare(b.book.title);
  }).slice(0, 6);

  relatedBooks.textContent = "";
  ranked.forEach(function (item, position) {
    relatedBooks.append(makeMiniCard(item.book, position));
  });

  if (ranked.length > 0) {
    setText("relatedTitle", "You might also like");
    related.hidden = false;
  }
}

function makeMiniCard(other, position) {
  const card = document.createElement("article");
  card.className = "mini-card card";
  card.style.animationDelay = Math.min(position * 0.05, 0.3) + "s";

  const title = document.createElement("h3");
  const link = document.createElement("a");
  link.className = "title-link";
  link.href = bookUrl(other.id);
  link.textContent = other.title;
  title.append(link);

  card.append(createCover(other), title);
  return card;
}

async function initBookPage() {
  setupHeader({ activeTab: null, showBack: true });
  await initSession();

  if (bookId === "") {
    bookLoading.hidden = true;
    document.title = "Book not found - Shelfwise";
    notFound.hidden = false;
    return;
  }

  const result = await apiFetch("api/book.php?id=" + encodeURIComponent(bookId));
  bookLoading.hidden = true;

  if (!result.ok || !result.data.book) {
    document.title = "Book not found - Shelfwise";
    notFound.hidden = false;
    return;
  }

  showBook(result.data.book);
}

initBookPage();
