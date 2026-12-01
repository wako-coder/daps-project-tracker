// Alpine.js ships with Livewire (loaded by @livewireScripts in the layout),
// so it is not imported here. Page-specific scripts go in this file.
import Sortable from 'sortablejs';

// The task board (resources/views/livewire/task-board.blade.php). Each column
// is a sortable list; dropping a card calls the Livewire action
// move(taskId, status, position), which checks permissions and saves the new
// order. Livewire then re-renders the columns from the database.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('taskBoard', () => ({
        init() {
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
                    onEnd: (event) => {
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
