(() => {
    'use strict';

    const pageSize = 10;

    document.querySelectorAll('.admin-main table').forEach((table) => {
        const rows = Array.from(table.tBodies).reduce(
            (allRows, body) => allRows.concat(Array.from(body.rows)),
            []
        );

        if (rows.length <= pageSize) {
            return;
        }

        const pageCount = Math.ceil(rows.length / pageSize);
        const section = table.closest('section');
        const heading = section ? section.querySelector('h1, h2, h3') : null;
        const pagination = document.createElement('nav');
        pagination.className = 'admin-pagination admin-table-pagination';
        pagination.setAttribute(
            'aria-label',
            heading
                ? `Pagination du tableau : ${heading.textContent.trim()}`
                : 'Pagination du tableau'
        );

        const previousButton = document.createElement('button');
        previousButton.type = 'button';
        previousButton.textContent = 'Précédent';

        const status = document.createElement('span');
        status.className = 'admin-table-pagination-status';
        status.setAttribute('aria-live', 'polite');
        status.setAttribute('aria-atomic', 'true');

        const nextButton = document.createElement('button');
        nextButton.type = 'button';
        nextButton.textContent = 'Suivant';

        pagination.append(previousButton, status, nextButton);

        let currentPage = 1;
        const showPage = (page) => {
            currentPage = Math.max(1, Math.min(page, pageCount));
            const start = (currentPage - 1) * pageSize;
            const end = Math.min(start + pageSize, rows.length);

            rows.forEach((row, index) => {
                row.hidden = index < start || index >= end;
            });

            previousButton.disabled = currentPage === 1;
            nextButton.disabled = currentPage === pageCount;
            status.textContent = `Page ${currentPage} sur ${pageCount} · Lignes ${start + 1}–${end} sur ${rows.length}`;
        };

        previousButton.addEventListener('click', () => showPage(currentPage - 1));
        nextButton.addEventListener('click', () => showPage(currentPage + 1));

        const container = table.closest('.admin-table-wrap') || table;
        container.insertAdjacentElement('afterend', pagination);
        showPage(1);
    });
})();
