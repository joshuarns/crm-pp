// Autocompletado de menciones (@Nombre) en un textarea.
// Uso: x-data="mentions([{ id, name, initials }, ...])" con x-ref="textarea".
document.addEventListener('alpine:init', () => {
    window.Alpine.data('mentions', (users) => ({
        users,
        open: false,
        results: [],
        active: 0,
        start: null,

        onInput(event) {
            const el = event.target;
            const before = el.value.slice(0, el.selectionStart);
            const match = before.match(/(^|\s)@([^\s@]{0,30})$/);

            if (!match) {
                return this.close();
            }

            const query = this.normalize(match[2]);
            this.start = el.selectionStart - match[2].length - 1;
            this.results = this.users
                .filter((user) => this.normalize(user.name).split(/\s+/).some((word) => word.startsWith(query))
                    || this.normalize(user.name).startsWith(query))
                .slice(0, 6);
            this.active = 0;
            this.open = this.results.length > 0;
        },

        onKeydown(event) {
            if (!this.open) {
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                this.active = (this.active + step + this.results.length) % this.results.length;
            } else if (event.key === 'Enter' || event.key === 'Tab') {
                event.preventDefault();
                event.stopImmediatePropagation();
                this.select(this.results[this.active]);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            }
        },

        select(user) {
            const el = this.$refs.textarea;
            const caret = el.selectionStart;
            const text = `@${user.name} `;

            el.value = el.value.slice(0, this.start) + text + el.value.slice(caret);
            const position = this.start + text.length;
            el.setSelectionRange(position, position);
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.focus();
            this.close();
        },

        close() {
            this.open = false;
            this.results = [];
        },

        normalize(value) {
            return value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        },
    }));
});
