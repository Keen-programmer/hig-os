document.addEventListener('DOMContentLoaded', function () {
    const board = document.querySelector('.pipeline-board');

    if (!board) {
        return;
    }

    let draggedCard = null;
    let originalStageId = null;
    let originalList = null;

    function showPipelineToast(message, isError) {
        const toast = document.querySelector('[data-pipeline-toast]');

        if (!toast) {
            return;
        }

        toast.textContent = message;
        toast.classList.toggle('is-error', Boolean(isError));
        toast.classList.add('is-visible');

        window.clearTimeout(toast.hideTimer);
        toast.hideTimer = window.setTimeout(function () {
            toast.classList.remove('is-visible');
        }, 2600);
    }

    function updateCounts() {
        document.querySelectorAll('.pipeline-column').forEach(function (column) {
            const count = column.querySelectorAll('.pipeline-card').length;
            const countBadge = column.querySelector('.pipeline-count');
            const emptyState = column.querySelector('.pipeline-empty');

            if (countBadge) {
                countBadge.textContent = String(count);
            }

            if (emptyState) {
                emptyState.hidden = count !== 0;
            }
        });
    }

    function moveCardBack() {
        if (!draggedCard || !originalList || !originalStageId) {
            return;
        }

        originalList.appendChild(draggedCard);
        draggedCard.dataset.stageId = originalStageId;
        updateCounts();
    }

    function setDropState(list, enabled) {
        list.classList.toggle('is-drop-target', enabled);
    }

    document.querySelectorAll('.pipeline-card').forEach(function (card) {
        card.addEventListener('dragstart', function (event) {
            draggedCard = card;
            originalStageId = card.dataset.stageId;
            originalList = card.closest('.pipeline-card-list');

            card.classList.add('is-dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.leadId);
        });

        card.addEventListener('dragend', function () {
            card.classList.remove('is-dragging');
            document.querySelectorAll('.pipeline-card-list').forEach(function (list) {
                setDropState(list, false);
            });
        });
    });

    document.querySelectorAll('.pipeline-card-list').forEach(function (list) {
        list.addEventListener('dragover', function (event) {
            if (!draggedCard) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            setDropState(list, true);
        });

        list.addEventListener('dragleave', function (event) {
            if (!list.contains(event.relatedTarget)) {
                setDropState(list, false);
            }
        });

        list.addEventListener('drop', function (event) {
            event.preventDefault();
            setDropState(list, false);

            if (!draggedCard) {
                return;
            }

            const newStageId = list.dataset.stageId;

            if (!newStageId || newStageId === originalStageId) {
                return;
            }

            list.appendChild(draggedCard);
            draggedCard.dataset.stageId = newStageId;
            updateCounts();

            const payload = new URLSearchParams();
            payload.append('lead_id', draggedCard.dataset.leadId);
            payload.append('stage_id', newStageId);

            fetch(board.dataset.updateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload.toString(),
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        if (!response.ok) {
                            throw data;
                        }

                        return data;
                    });
                })
                .then(function (data) {
                    if (!data || !data.success) {
                        throw data || {};
                    }

                    originalStageId = newStageId;
                    originalList = list;
                    showPipelineToast(data.message || 'Pipeline updated successfully.');
                })
                .catch(function (error) {
                    moveCardBack();
                    showPipelineToast(error && error.message ? error.message : 'Pipeline update failed. Please try again.', true);
                });
        });
    });

    updateCounts();
});
