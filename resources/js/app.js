// Alpine.js ships with Livewire (loaded by @livewireScripts in the layout),
// so it is not imported here. Page-specific scripts go in this file.
import Sortable from 'sortablejs';

// The task board (resources/views/livewire/task-board.blade.php). Each column
// is a sortable list; dropping a card calls the Livewire action
// move(taskId, status, position), which checks permissions and saves the new
// order. Livewire then re-renders the columns from the database.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskBoard', () => ({
        dragging: false,

        init() {
            // Other people's moves show up within 15 seconds, but never in the middle of a drag.
            setInterval(() => {
                if (!this.dragging && document.visibilityState === 'visible') {
                    this.$wire.$refresh();
                }
            }, 15000);

            this.$el.querySelectorAll('[data-board-column]').forEach((column) => {
                Sortable.create(column, {
                    group: 'task-board',
                    draggable: '[data-task-id]',
                    animation: 150,
                    // The card's own controls keep working; a touch must rest a moment so the page can still scroll.
                    filter: 'a, select, option, label',
                    preventOnFilter: false,
                    delay: 150,
                    delayOnTouchOnly: true,
                    onStart: () => { this.dragging = true; },
                    onEnd: (event) => {
                        this.dragging = false;

                        if (event.from === event.to && event.oldDraggableIndex === event.newDraggableIndex) {
                            return;
                        }

                        this.$wire.move(Number(event.item.dataset.taskId), event.to.dataset.boardColumn, event.newDraggableIndex);
                    },
                });
            });
        },
    }));
});

// The project timeline (resources/views/tasks/timeline.blade.php). Dragging a
// bar moves the task by whole days; dragging its right end changes the due
// date. Nothing is saved on release: the dates panel opens with the new
// dates, to confirm, adjust or cancel. The same panel opens from each task's
// "Dates" button, for keyboard use.
document.addEventListener('alpine:init', () => {
    const addDays = (date, days) => {
        if (!date) return date;
        const d = new Date(date + 'T00:00:00Z');
        d.setUTCDate(d.getUTCDate() + days);
        return d.toISOString().slice(0, 10);
    };

    window.Alpine.data('timelineDrag', (days) => ({
        task: null,
        start: '',
        due: '',

        open(task) {
            this.task = task;
            this.start = task.start || '';
            this.due = task.due || '';
        },

        cancel() {
            this.task = null;
            // Put any dragged bar back where the page drew it.
            this.$el.querySelectorAll('[data-dragged]').forEach((bar) => {
                bar.style.transform = '';
                bar.style.width = bar.dataset.width;
                delete bar.dataset.dragged;
            });
        },

        drag(event, mode, task) {
            if (event.button !== 0) return;
            const bar = mode === 'end' ? event.target.parentElement : event.currentTarget;
            const track = bar.parentElement;
            const dayWidth = track.getBoundingClientRect().width / days;
            const x0 = event.clientX;
            const width0 = bar.getBoundingClientRect().width;
            let moved = 0;

            bar.dataset.dragged = '1';
            bar.dataset.width ??= bar.style.width;
            bar.setPointerCapture?.(event.pointerId);

            const onMove = (e) => {
                moved = Math.round((e.clientX - x0) / dayWidth);
                if (mode === 'move') {
                    bar.style.transform = `translateX(${moved * dayWidth}px)`;
                } else {
                    bar.style.width = Math.max(dayWidth, width0 + moved * dayWidth) + 'px';
                }
            };

            const onUp = () => {
                bar.removeEventListener('pointermove', onMove);
                bar.removeEventListener('pointerup', onUp);
                if (moved === 0) {
                    this.cancel();
                    return;
                }
                this.open(task);
                if (mode === 'move') {
                    this.start = addDays(task.start, moved);
                    this.due = addDays(task.due, moved);
                } else {
                    // Not before the start: a task lasts at least its first day.
                    const due = addDays(task.due || task.start, moved);
                    this.due = task.start && due < task.start ? task.start : due;
                }
            };

            bar.addEventListener('pointermove', onMove);
            bar.addEventListener('pointerup', onUp);
        },
    }));
});

// "Someone else changed this page" (resources/views/partials/live-changes.blade.php).
// Every 20 seconds while the tab is visible, ask whether the page's data has
// changed since it was drawn. A change made by someone else shows a notice
// with a Reload button; nothing is reloaded under the person's hands.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('liveChanges', (url, stamp) => ({
        stamp,
        by: null,
        seen: null,

        init() {
            setInterval(() => this.check(), 20000);
        },

        // "Later": quiet until the next change.
        dismiss() {
            this.stamp = this.seen;
            this.by = null;
        },

        async check() {
            if (this.by !== null || document.visibilityState !== 'visible') return;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) return;
                const data = await response.json();
                if (data.stamp === this.stamp) return;
                if (data.mine) {
                    this.stamp = data.stamp;
                } else {
                    this.seen = data.stamp;
                    this.by = data.by || '';
                }
            } catch (e) {
                // Offline for a moment: try again next time.
            }
        },
    }));
});

