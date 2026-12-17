import Alpine from "alpinejs";
import gsap from "gsap";
import { SplitText } from "gsap/SplitText";

gsap.registerPlugin(SplitText);

window.Alpine = Alpine;
window.gsap = gsap;

// Home page hero (see the hero component): crossfades the slides uploaded on Manage Home Page, each one shown for a few seconds.
// The pills show the current slide and jump to another. "count" is the number of slides and "start" the one shown first (picked at random for each visit);
// the slide layers are the children of x-ref="slides"
Alpine.data("heroCarousel", (count, start = 0) => ({
    slide: start,
    timer: null,
    delay: 6000,
    reducedMotion: window.matchMedia("(prefers-reduced-motion: reduce)").matches,

    init() {
        if (count < 2) return;

        // Only the slide shown first comes with the page. The next one is fetched once the page has finished loading,
        // so it doesn't slow down the first; each later one a turn before it is shown (see show)
        if (document.readyState === "complete") this.loadNext();
        else window.addEventListener("load", () => this.loadNext(), { once: true });

        // No automatic movement for visitors who asked for less motion: the pills still change the slide
        if (!this.reducedMotion) this.play();
    },

    destroy() {
        clearInterval(this.timer);
    },

    // The page holds a mobile and a desktop hero; only the one of the current screen size is displayed
    visible() {
        return this.$el.offsetParent !== null;
    },

    // A slide's image not fetched yet: its layer still holds it in data-image
    pending(index) {
        return Boolean(this.$refs.slides.children[index]?.dataset.image);
    },

    load(index) {
        const layer = this.$refs.slides.children[index];
        if (layer?.dataset.image) {
            layer.style.backgroundImage = `url('${layer.dataset.image}')`;
            delete layer.dataset.image;
        }
    },

    // The slide after the current one, fetched ahead so it is ready when its turn comes (the hidden hero fetches nothing)
    loadNext() {
        if (this.visible()) this.load((this.slide + 1) % count);
    },

    play() {
        clearInterval(this.timer);
        this.timer = setInterval(() => {
            if (!this.visible()) return;

            const next = (this.slide + 1) % count;

            // Not fetched yet (this hero was just shown by a resize): this turn fetches it, the next one moves on
            if (this.pending(next)) return this.load(next);

            this.show(next);
        }, this.delay);
    },

    // A pill was clicked: that slide is fetched if needed, and stays its full time before the carousel moves on
    go(index) {
        this.show(index);
        if (!this.reducedMotion) this.play();
    },

    show(index) {
        if (index === this.slide) return;

        this.load(index); // Already fetched, except for a pill clicked early

        const layers = [...this.$refs.slides.children];
        const duration = this.reducedMotion ? 0 : 1.4;

        // Crossfade, the new image settling from slightly closer. Every other layer fades out,
        // so one still fading in from a quick click on another pill doesn't stay half shown
        gsap.to(layers.filter((layer, position) => position !== index), { opacity: 0, duration, ease: "power2.inOut", overwrite: true });
        gsap.fromTo(
            layers[index],
            { opacity: 0, scale: this.reducedMotion ? 1 : 1.06 },
            { opacity: 1, scale: 1, duration, ease: "power2.inOut", overwrite: true },
        );

        this.slide = index;
        this.loadNext();
    },
}));

// Rich text field of the dashboards (see the inputs.rich-text component): edits HTML with the browser's own editing
// (contenteditable). "html" is what the hidden field sends; a form can bind it with x-model (x-modelable). Only the
// tags the public pages keep are written: paragraphs, bold, italic, underline, h3 headings, lists and links; the
// server cleans the result again (App\Support\SafeHtml)
Alpine.data("richText", (initial = "") => ({
    html: initial,
    active: {}, // Formats at the cursor (bold, italic...): their toolbar buttons show pressed

    init() {
        this.$refs.editor.innerHTML = this.html;

        // The form shows another text (e.g. the modal opened for another event): the editor shows it, unless it is
        // what was just typed
        this.$watch("html", (value) => {
            if ((value ?? "") !== this.$refs.editor.innerHTML) this.$refs.editor.innerHTML = value ?? "";
        });
    },

    // Typing in an empty editor starts a paragraph, so each line is a <p> (not bare text or a <div>)
    ready() {
        document.execCommand("defaultParagraphSeparator", false, "p");
        document.execCommand("styleWithCSS", false, false); // <b>, <i>, <u>: no style attributes
        if (this.$refs.editor.innerHTML.trim() === "") this.$refs.editor.innerHTML = "<p><br></p>";
    },

    sync() {
        this.html = this.$refs.editor.innerHTML;
        this.update();
    },

    // Toolbar buttons pressed for the formats at the cursor
    update() {
        const block = document.queryCommandValue("formatBlock").toLowerCase();
        this.active = Object.fromEntries(
            ["bold", "italic", "underline", "insertUnorderedList", "insertOrderedList"].map((name) => [name, document.queryCommandState(name)]),
        );
        this.active.heading = block === "h3";
    },

    command(name, value = null) {
        this.$refs.editor.focus();
        this.ready();
        document.execCommand(name, false, value);
        this.sync();
    },

    // Heading (h3) on the paragraph at the cursor; again turns it back into a paragraph
    heading() {
        this.$refs.editor.focus();
        this.command("formatBlock", document.queryCommandValue("formatBlock").toLowerCase() === "h3" ? "p" : "h3");
    },

    // Link on the selected text: asks for its address; an empty address removes the link
    link() {
        const url = window.prompt(this.$el.dataset.linkPrompt, "https://");
        if (url === null) return;

        const address = url.trim();
        if (address === "" || address === "https://") return this.command("unlink");

        this.command("createLink", address);
    },

    // Plain paragraphs again: no bold, italic, underline, heading, list or link
    clear() {
        this.command("removeFormat");
        this.command("unlink");
        if (document.queryCommandState("insertUnorderedList")) this.command("insertUnorderedList");
        if (document.queryCommandState("insertOrderedList")) this.command("insertOrderedList");
        this.command("formatBlock", "p");
    },

    // Pasted text comes in as plain text: a blank line starts a new paragraph, a line break stays one
    paste(event) {
        const escape = (text) => text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
        const paragraphs = event.clipboardData.getData("text/plain").replace(/\r\n?/g, "\n").trim().split(/\n\s*\n/);
        const lines = (paragraph) => escape(paragraph).replace(/\n/g, "<br>");

        // One paragraph goes into the one at the cursor; several become paragraphs of their own
        const html = paragraphs.length > 1 ? paragraphs.map((paragraph) => `<p>${lines(paragraph)}</p>`).join("") : lines(paragraphs[0]);

        this.ready();
        document.execCommand("insertHTML", false, html);
        this.sync();
    },
}));

// Import Calendar Events modal of Manage Schedule (manage-schedule::import-modal): asks the site for a week of the ministry's
// Google Calendar, then adds or removes one event at a time. Every answer holds the whole week again, since adding one event
// can put another in conflict. Closing after a change reloads the page on that week
Alpine.data("importCalendar", (config) => ({
    open: false,
    loading: false,
    date: null, // Day of the week asked for (null: next week)
    week: null, // { start, previous, next, label } of the week shown
    rows: [],
    error: null, // The week could not be read
    failed: null, // { id, message } of the last event that could not be added or removed
    confirming: null, // Event whose trash can was clicked: asks before removing it
    busy: null, // Event being added or removed: one at a time
    changedWeek: null, // Last week changed: shown when the modal closes
    profile: config.profile,

    show() {
        this.open = true;
        this.$nextTick(() => this.$refs.close.focus());
        this.load(null);
    },

    close() {
        if (!this.open || this.busy !== null) return;
        this.open = false;

        if (this.changedWeek) {
            window.location.href = window.location.pathname + "?" + new URLSearchParams({ view: config.view, date: this.changedWeek });
        }
    },

    get days() {
        const days = [];
        this.rows.forEach((row) => {
            if (days.at(-1)?.name !== row.day) days.push({ name: row.day, rows: [] });
            days.at(-1).rows.push(row);
        });
        return days;
    },

    async load(date, refresh = false) {
        if (this.loading || this.busy !== null) return;
        this.date = date;
        this.loading = true;
        this.error = this.failed = this.confirming = null;

        const query = new URLSearchParams({ ...(date && { date }), ...(refresh && { refresh: 1 }) });
        try {
            this.receive(await this.request(config.url + "?" + query));
        } catch (error) {
            this.error = error.message;
        } finally {
            this.loading = false;
        }
    },

    add(row) {
        return this.change(row, config.url, { google_event_id: row.google_event_id, minimum_profile: this.profile });
    },

    remove(row) {
        return this.change(row, row.destroy_url, { _method: "DELETE" });
    },

    async change(row, url, data) {
        if (this.busy !== null) return;
        this.busy = row.google_event_id;
        this.failed = this.confirming = null;

        try {
            this.receive(await this.request(url, { ...data, date: this.week.start }));
            this.changedWeek = this.week.start;
        } catch (error) {
            this.failed = { id: row.google_event_id, message: error.message };
        } finally {
            this.busy = null;
        }
    },

    receive(data) {
        this.week = data.week;
        this.date = data.week.start;
        this.rows = data.rows;
    },

    // GET, or POST with data. Anything but a good answer throws an error with a message to show
    async request(url, data = null) {
        let response, body;
        try {
            response = await fetch(url, {
                method: data ? "POST" : "GET",
                headers: { Accept: "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": config.token },
                body: data ? JSON.stringify(data) : undefined,
            });
            body = await response.json();
        } catch (e) {
            throw new Error(config.text.failed); // No connection, or not an answer of the site's own
        }

        if ([401, 419].includes(response.status)) throw new Error(config.text.expired);
        // The site's own messages: not allowed, no longer in the calendar, Google can't be reached
        if (!response.ok) throw new Error(([403, 404, 502].includes(response.status) && body.message) || config.text.failed);

        return body;
    },
}));

// Dashboard uploads (see the upload-progress component): the page sends the form itself to show how much of it has gone,
// then goes where the server sends it (UploadRedirect middleware), and that page shows the usual status message or errors.
// A form uses it with @submit.prevent="$store.upload.send($el)"; its buttons with :disabled="$store.upload.uploading". One upload at a time
Alpine.store("upload", {
    form: null, // The form being sent: only its upload-progress shows the bar
    failed: null, // The form whose last upload failed: only its upload-progress says so
    tooLarge: false, // That failure was the files being larger together than the server accepts (its post_max_size)
    uploading: false,
    done: false, // Saved by the server: the page is going to the result
    progress: 0, // Percentage of the form sent so far

    init() {
        // Leaving the page (link, reload, closing the tab) while a file is on its way asks first; the browser writes the question
        window.addEventListener("beforeunload", (event) => {
            if (this.uploading && !this.done) event.preventDefault();
        });

        // Page brought back by the browser's Back button: its buttons work again
        window.addEventListener("pageshow", (event) => {
            if (event.persisted) {
                this.form = null;
                this.uploading = false;
            }
        });
    },

    send(form) {
        if (this.uploading) return;

        // Files larger together than the server accepts (data-max-request-bytes, from the upload-progress component):
        // refused before sending, rather than after uploading them all
        const maxBytes = Number(form.querySelector("[data-max-request-bytes]")?.dataset.maxRequestBytes || 0);
        const totalBytes = [...form.querySelectorAll('input[type="file"]')]
            .flatMap((input) => [...input.files])
            .reduce((total, file) => total + file.size, 0);

        if (maxBytes && totalBytes > maxBytes) {
            this.fail(form, true);
            return;
        }

        this.form = form;
        this.failed = null;
        this.tooLarge = false;
        this.uploading = true;
        this.done = false;
        this.progress = 0;

        const request = new XMLHttpRequest();
        request.open("POST", form.action); // PUT forms send it in their _method field
        request.setRequestHeader("X-Upload-Progress", "1");

        request.upload.addEventListener("progress", (event) => {
            if (event.lengthComputable) this.progress = Math.round((event.loaded / event.total) * 100);
        });

        // Redirected: the bar and the disabled buttons stay until the new page comes, without asking about leaving.
        // Anything else (file over the server's limit, expired page, no connection) is a failure, and the files chosen
        // are still there to try again
        request.addEventListener("load", () => {
            let redirect = null;
            try {
                redirect = JSON.parse(request.responseText).redirect;
            } catch (e) {}

            if (redirect) {
                this.done = true;
                window.location.href = redirect;
            } else {
                this.fail(form, request.status === 413); // 413: refused by the server as too large
            }
        });
        request.addEventListener("error", () => this.fail(form));
        request.addEventListener("abort", () => this.fail(form));

        request.send(new FormData(form));
    },

    fail(form, tooLarge = false) {
        this.form = null;
        this.failed = form;
        this.tooLarge = tooLarge;
        this.uploading = false;
    },
});

Alpine.start();

// Home page hero, when the page loads: the dark overlay fades in over 2 seconds and the heading appears letter by letter.
// Both start hidden in the hero component (data-hero-overlay, data-hero-title)
function animateHero() {
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    document.querySelectorAll("[data-hero]").forEach((hero) => {
        const overlay = hero.querySelector("[data-hero-overlay]");
        const title = hero.querySelector("[data-hero-title]");

        // Visitors who asked for less motion get both right away
        if (reducedMotion) {
            gsap.set(overlay, { opacity: 1 });
            gsap.set(title, { visibility: "visible" });
            return;
        }

        gsap.to(overlay, { opacity: 1, duration: 2, ease: "power1.out" });

        // Words stay whole when the heading wraps; screen readers still get the sentence (SplitText labels the heading)
        const split = SplitText.create(title, { type: "words,chars" });

        gsap.set(title, { visibility: "visible" });
        gsap.from(split.chars, {
            opacity: 0,
            y: 24,
            duration: 0.6,
            ease: "power3.out",
            stagger: { amount: 1.4 }, // First to last letter, whatever the length of the heading
            delay: 0.3,
        });
    });
}

animateHero();

// Dark / light switch of the header (see the theme-toggle component). The page holds two, desktop and mobile menu:
// both follow data-theme on <html>, which the layout sets to the saved choice before the page is drawn
const themeToggles = document.querySelectorAll("[data-theme-toggle]");

function syncThemeToggles() {
    const light = document.documentElement.dataset.theme === "light";
    themeToggles.forEach((toggle) => toggle.setAttribute("aria-checked", light)); // For screen readers
}

themeToggles.forEach((toggle) =>
    toggle.addEventListener("click", () => {
        const theme = document.documentElement.dataset.theme === "light" ? "dark" : "light";
        document.documentElement.dataset.theme = theme;
        syncThemeToggles();

        // Some browsers refuse localStorage in private mode: the choice then lasts until the next page
        try {
            localStorage.setItem("theme", theme);
        } catch (e) {}
    }),
);

syncThemeToggles();

document.querySelector("#hamburger").addEventListener("click", function () {
    const menu = document.querySelector("#mobile-menu");
    const open = menu.classList.toggle("hidden") === false;
    this.setAttribute("aria-expanded", open); // Screen readers say whether the menu is open
});
