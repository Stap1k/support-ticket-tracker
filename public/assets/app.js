'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('createModal');
    const openBtn = document.getElementById('openModalBtn');
    const closeTargets = document.querySelectorAll('[data-close-modal]');
    const createForm = document.getElementById('createTicketForm');
    const formError = document.getElementById('formError');

    const openModal = () => {
        if (!modal) return;
        modal.hidden = false;
        const firstInput = document.getElementById('ticketTitle');
        if (firstInput) firstInput.focus();
    };

    const closeModal = () => {
        if (!modal) return;
        modal.hidden = true;
        if (formError) {
            formError.hidden = true;
            formError.textContent = '';
        }
    };

    if (openBtn) {
        openBtn.addEventListener('click', openModal);
    }

    closeTargets.forEach((el) => {
        el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal && !modal.hidden) {
            closeModal();
        }
    });

    // Клиентская валидация формы создания тикета
    if (createForm) {
        createForm.addEventListener('submit', (event) => {
            const title = document.getElementById('ticketTitle')?.value.trim() || '';
            const email = document.getElementById('ticketEmail')?.value.trim() || '';
            const desc = document.getElementById('ticketDesc')?.value.trim() || '';

            const showError = (message) => {
                event.preventDefault();
                if (!formError) return;
                formError.textContent = message;
                formError.hidden = false;
            };

            if (title.length < 4) {
                return showError('Тема тикета должна содержать минимум 4 символа.');
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                return showError('Введите корректный email клиента.');
            }
            if (desc.length < 10) {
                return showError('Опишите проблему подробнее (минимум 10 символов).');
            }

            if (formError) {
                formError.hidden = true;
            }
        });
    }

    // Подтверждение опасных действий (например, удаление тикета)
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Подтвердите действие.';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // Автоотправка фильтров по смене select
    const filterForm = document.getElementById('filterForm');
    if (filterForm) {
        ['status', 'priority'].forEach((id) => {
            const select = document.getElementById(id);
            if (select) {
                select.addEventListener('change', () => filterForm.submit());
            }
        });
    }
});
