import axios from 'axios';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export default function chatRoom() {
    // Keep connection objects outside Alpine's reactive proxies.
    let echo, refreshTimer, pollTimer;
    let version = 0;

    return {
        messages: [],
        page: 1,
        last: 1,
        mine: false,
        viewer: null,
        draft: '',
        editing: null,
        saving: false,
        loading: true,
        error: '',
        status: 'Connecting…',

        init() {
            this.viewer = Number(this.$el.dataset.user);
            this.load();
            this.fallback();
            if (!import.meta.env.VITE_REVERB_APP_KEY || this.$el.dataset.broadcast !== 'reverb') return;

            echo = new Echo({
                broadcaster: 'reverb',
                Pusher,
                key: import.meta.env.VITE_REVERB_APP_KEY,
                wsHost: import.meta.env.VITE_REVERB_HOST,
                wsPort: Number(import.meta.env.VITE_REVERB_PORT),
                wssPort: Number(import.meta.env.VITE_REVERB_PORT),
                forceTLS: import.meta.env.VITE_REVERB_SCHEME === 'https',
                enabledTransports: ['ws', 'wss'],
            });
            const channel = echo.private('message');
            channel.subscribed(() => {
                clearInterval(pollTimer);
                pollTimer = null;
                this.status = 'Live';
                this.load();
            }).error(() => this.fallback());
            echo.connector.pusher.connection.bind('state_change', ({ current }) => {
                if (current !== 'connected') this.fallback();
            });
            // Re-read the current page so deletions, filters and page boundaries stay consistent.
            for (const event of ['MessageSent', 'MessageUpdated', 'MessageDeleted']) {
                channel.listen('.' + event, () => {
                    clearTimeout(refreshTimer);
                    refreshTimer = setTimeout(() => this.load(), 350);
                });
            }
        },

        fallback() {
            this.status = 'Refreshes every 15s';
            pollTimer ??= setInterval(() => this.load(), 15000);
        },

        destroy() {
            echo?.disconnect();
            clearInterval(pollTimer);
            clearTimeout(refreshTimer);
        },

        async load(page = this.page) {
            const ticket = ++version;
            this.loading = true;
            try {
                const { data } = await axios.get('/api/messages', {
                    params: { page, user_id: this.mine ? this.viewer : undefined },
                });
                if (ticket !== version) return;
                if (page > data.meta.last_page) return this.load(data.meta.last_page);
                this.messages = data.data;
                this.page = page;
                this.last = data.meta.last_page;
                if (this.error === 'Cannot refresh messages.') this.error = '';
            } catch {
                if (ticket === version) this.error = 'Cannot refresh messages.';
            } finally {
                if (ticket === version) this.loading = false;
            }
        },

        edit(message) {
            this.editing = message?.id ?? null;
            this.draft = message?.content ?? '';
            this.error = '';
            this.$refs.composer.focus();
        },

        async save() {
            if (this.saving || !this.draft.trim()) return;
            this.saving = true;
            this.error = '';
            try {
                const body = { content: this.draft.trim() };
                const page = this.editing ? this.page : 1;
                if (this.editing) await axios.put('/api/messages/' + this.editing, body);
                else await axios.post('/api/messages', body);
                this.edit(null);
                await this.load(page);
            } catch (error) {
                this.error = error.response?.data?.errors?.content?.[0] ?? 'Could not save your message. Your draft is still here.';
            } finally {
                this.saving = false;
            }
        },

        async remove(id) {
            if (this.saving || !window.confirm('Delete this message?')) return;
            this.saving = true;
            this.error = '';
            try {
                await axios.delete('/api/messages/' + id);
                if (this.editing === id) this.edit(null);
                await this.load();
            } catch {
                this.error = 'Could not delete the message.';
            } finally {
                this.saving = false;
            }
        },
    };
}
