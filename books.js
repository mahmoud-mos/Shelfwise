/* ==========================================================================
   books.js - the book catalogue (DATA ONLY)
   --------------------------------------------------------------------------
   Every book has a UNIQUE `id` (a "slug"). The library, the URLs
   (book.html?id=dune) and the recommendations all use this id.
   We never use the position of a book in the array any more, so adding,
   removing or re-ordering books can NOT break a user's saved library.

   Fields
     id           unique text id, lowercase with dashes
     title        book title
     author       author name(s)
     genre        one genre (used for tags, search and recommendations)
     series       series name, or "" when the book is standalone
     price        number (sample price in US dollars, NOT a real shop price)
     pages        number of pages (sample data)
     color        background colour of the generated cover
     description  one or two sentences shown in the info box / book page

   Later (Phase 2) this array can be replaced by data from the Google Books API.
   ========================================================================== */

const books = [
  { id: "dune", title: "Dune", author: "Frank Herbert", genre: "Science Fiction", series: "Dune", price: 12.99, pages: 412, color: "#3f7cac",
    description: "A noble heir is sent to a desert planet where one resource shapes empires." },
  { id: "dune-messiah", title: "Dune Messiah", author: "Frank Herbert", genre: "Science Fiction", series: "Dune", price: 11.99, pages: 256, color: "#3f7cac",
    description: "Years after the war, holding power turns out to cost more than winning it." },
  { id: "neuromancer", title: "Neuromancer", author: "William Gibson", genre: "Science Fiction", series: "Sprawl", price: 10.99, pages: 271, color: "#3f7cac",
    description: "A washed-up hacker is hired for one last job inside a corporate network." },
  { id: "the-left-hand-of-darkness", title: "The Left Hand of Darkness", author: "Ursula K. Le Guin", genre: "Science Fiction", series: "Hainish Cycle", price: 11.49, pages: 304, color: "#3f7cac",
    description: "An envoy travels to a frozen world where people have no fixed gender." },
  { id: "a-wizard-of-earthsea", title: "A Wizard of Earthsea", author: "Ursula K. Le Guin", genre: "Fantasy", series: "Earthsea", price: 9.99, pages: 183, color: "#4f7f4c",
    description: "A proud young mage learns the price of a spell cast out of pride." },
  { id: "the-tombs-of-atuan", title: "The Tombs of Atuan", author: "Ursula K. Le Guin", genre: "Fantasy", series: "Earthsea", price: 9.99, pages: 163, color: "#4f7f4c",
    description: "A girl raised as a priestess guards a buried temple until a stranger arrives." },
  { id: "the-hobbit", title: "The Hobbit", author: "J.R.R. Tolkien", genre: "Fantasy", series: "Middle-earth", price: 10.99, pages: 310, color: "#4f7f4c",
    description: "A reluctant homebody joins a company of dwarves to reclaim a stolen mountain." },
  { id: "murder-on-the-orient-express", title: "Murder on the Orient Express", author: "Agatha Christie", genre: "Mystery", series: "Hercule Poirot", price: 8.99, pages: 256, color: "#b2573f",
    description: "A murder on a snowbound train and a carriage full of suspects." },
  { id: "the-abc-murders", title: "The ABC Murders", author: "Agatha Christie", genre: "Mystery", series: "Hercule Poirot", price: 8.99, pages: 256, color: "#b2573f",
    description: "A killer sends the detective alphabetical warnings before each crime." },
  { id: "gone-girl", title: "Gone Girl", author: "Gillian Flynn", genre: "Thriller", series: "", price: 13.99, pages: 432, color: "#4f6f82",
    description: "A wife disappears on her anniversary and her husband becomes the prime suspect." },
  { id: "pride-and-prejudice", title: "Pride and Prejudice", author: "Jane Austen", genre: "Classics", series: "", price: 6.99, pages: 279, color: "#8c6f2e",
    description: "Sharp-tongued Elizabeth Bennet and proud Mr Darcy misjudge each other." },
  { id: "kafka-on-the-shore", title: "Kafka on the Shore", author: "Haruki Murakami", genre: "Literary Fiction", series: "", price: 15.99, pages: 467, color: "#b5637f",
    description: "A runaway teenager and an old man who talks to cats follow converging paths." },
  { id: "sapiens", title: "Sapiens", author: "Yuval Noah Harari", genre: "Nonfiction", series: "", price: 16.99, pages: 443, color: "#2f8277",
    description: "A fast tour of how humans came to dominate the planet." },
  { id: "atomic-habits", title: "Atomic Habits", author: "James Clear", genre: "Nonfiction", series: "", price: 14.99, pages: 320, color: "#2f8277",
    description: "How tiny daily changes compound into lasting habits." },
  { id: "the-pragmatic-programmer", title: "The Pragmatic Programmer", author: "Andrew Hunt & David Thomas", genre: "Technology", series: "", price: 39.99, pages: 352, color: "#3a6fd0",
    description: "Practical habits for writing software you can keep changing." },
  { id: "algorithms-to-live-by", title: "Algorithms to Live By", author: "Brian Christian & Tom Griffiths", genre: "Technology", series: "", price: 17.99, pages: 368, color: "#3a6fd0",
    description: "What computer science can teach us about everyday decisions." }
];
