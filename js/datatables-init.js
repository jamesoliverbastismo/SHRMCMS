document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.DataTable !== 'function') {
        console.error('DataTables failed to load; SHRCMS tables were left unchanged.');
        return;
    }

    document.querySelectorAll('table:not([data-no-datatables])').forEach(function (table) {
        const body = table.tBodies[0];
        let emptyMessage = '';

        if (body && body.rows.length === 1) {
            const emptyCell = body.rows[0].querySelector('td[colspan]');
            if (emptyCell) {
                emptyMessage = emptyCell.textContent.trim().replace(/\s+/g, ' ');
                body.deleteRow(0);
            }
        }

        const actionColumns = Array.from(table.tHead.rows[0].cells)
            .map(function (cell, index) {
                return /action|management|review|update/i.test(cell.textContent) ? index : -1;
            })
            .filter(function (index) {
                return index !== -1;
            });

        new DataTable(table, {
            autoWidth: false,
            responsive: true,
            order: [],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: actionColumns.length
                ? [{ targets: actionColumns, orderable: false, searchable: false }]
                : [],
            language: {
                emptyTable: emptyMessage || 'No records available.',
                zeroRecords: 'No matching records found.',
                lengthMenu: 'Show _MENU_ entries',
                search: 'Search:',
                info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                infoEmpty: 'Showing 0 to 0 of 0 entries',
                infoFiltered: '(filtered from _MAX_ total entries)',
                paginate: {
                    previous: 'Previous',
                    next: 'Next'
                }
            }
        });
    });
});
