/* ==========================================================================
   ask.js - Ask AI page controller
   ========================================================================== */

"use strict";

const askForm = document.getElementById("askForm");
const askInput = document.getElementById("askInput");
const askFormError = document.getElementById("askFormError");
const askInputError = document.getElementById("askInputError");
const askSubmitBtn = document.getElementById("askSubmitBtn");
const askResultSection = document.getElementById("askResultSection");
const askAnswer = document.getElementById("askAnswer");
const askBooksSection = document.getElementById("askBooksSection");
const askBooks = document.getElementById("askBooks");

askInput.addEventListener("keydown", function (event) {
  if (event.key === "Enter" && !event.shiftKey) {
    event.preventDefault();
    if (!askSubmitBtn.disabled) {
      if (typeof askForm.requestSubmit === "function") {
        askForm.requestSubmit();
      } else {
        askSubmitBtn.click();
      }
    }
  }
});

function setAskError(message) {
  if (message) {
    askInput.classList.add("invalid");
    askInput.setAttribute("aria-invalid", "true");
    askInputError.textContent = message;
    askInputError.hidden = false;
  } else {
    askInput.classList.remove("invalid");
    askInput.removeAttribute("aria-invalid");
    askInputError.textContent = "";
    askInputError.hidden = true;
  }
}

function setAskFormError(message) {
  if (message) {
    askFormError.textContent = message;
    askFormError.hidden = false;
  } else {
    askFormError.textContent = "";
    askFormError.hidden = true;
  }
}

function renderAskBooks(books) {
  askBooks.textContent = "";
  if (!Array.isArray(books) || books.length === 0) {
    askBooksSection.hidden = true;
    return;
  }
  books.forEach(function (book) {
    const card = document.createElement("article");
    card.className = "mini-card card";

    const title = document.createElement("h3");
    const link = document.createElement("a");
    link.className = "title-link";
    link.href = bookUrl(book.id);
    link.textContent = book.title;
    title.append(link);

    const meta = document.createElement("p");
    meta.className = "muted";
    meta.textContent = book.author + " · " + book.genre;

    card.append(createCover(book), title, meta);
    askBooks.append(card);
  });
  askBooksSection.hidden = false;
}

askForm.addEventListener("submit", async function (event) {
  event.preventDefault();
  const query = askInput.value.trim();

  setAskError(null);
  setAskFormError(null);

  if (query === "") {
    setAskError("Please describe what you want to read.");
    askInput.focus();
    return;
  }
  if (query.length > 500) {
    setAskError("Please keep your request under 500 characters.");
    askInput.focus();
    return;
  }

  askSubmitBtn.disabled = true;
  askSubmitBtn.textContent = "Thinking...";
  askResultSection.hidden = true;
  askBooksSection.hidden = true;
  askAnswer.textContent = "";
  askBooks.textContent = "";

  const result = await apiFetch("api/ask.php", {
    method: "POST",
    body: { query: query }
  });

  askSubmitBtn.disabled = false;
  askSubmitBtn.textContent = "Ask AI";

  if (!result.ok) {
    const err = result.error || { message: "Something went wrong.", fields: {} };
    if (err.fields && err.fields.query) {
      setAskError(err.fields.query);
    } else {
      setAskFormError(err.message || "Something went wrong.");
    }
    return;
  }

  askAnswer.textContent = result.data.answer || "No answer returned.";
  askResultSection.hidden = false;
  renderAskBooks(result.data.books || []);
});

async function initAskPage() {
  setupHeader({ activeTab: "ask", showBack: true });
  await initSession();
}

initAskPage();