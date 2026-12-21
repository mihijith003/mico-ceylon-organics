    // ---- Completion ----
    $('#btnComplete').on('click', function () {
        var locations = @json($completion['locations']), qty = {{ $completion['suggested'] }};
        Swal.fire({
            title: 'Complete {{ $batch->batch_no }}', showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Complete',
            html: '<div class="text-left small">' +
                '<div class="mb-2">Sellable quantity from the grading: <strong>' + qty.toFixed(3) + ' kg</strong>. One stock batch is created for each sellable grade. Rejects add no stock.</div>' +
                '<label class="mb-0">Finished goods location (for all grades)</label><select id="kLoc" class="swal2-select w-100 mx-0 mt-1"><option value="">Select…</option>' +
                locations.map(function (l) { return '<option value="' + l.id + '">' + esc(l.name) + '</option>'; }).join('') + '</select>' +
                (locations.length ? '' : '<div class="text-danger mt-2">No active finished-goods storage location exists. Add one first.</div>') + '</div>',
            preConfirm: function () {
                var d = { storage_location_id: $('#kLoc').val() };
                if (!d.storage_location_id) { Swal.showValidationMessage('Choose a location.'); return false; }
                return d;
            }
        }).then(function (r) { if (r.isConfirmed) send('complete', r.value); });
    });
