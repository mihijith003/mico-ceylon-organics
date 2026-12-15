    var dryers = @json($drying['dryers']), toLoad = {{ $drying['to_load'] }}, locations = @json($completion['locations']), suggested = {{ $completion['suggested'] }};
    function empOpts() {
        return '<option value="">Select…</option>' + employees.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }).join('');
    }

    $('#btnLoadDryer').on('click', function () {
        if (!dryers.length) { Swal.fire({ icon: 'info', title: 'No dryer free', text: 'Every active dryer is in use or unavailable.' }); return; }
        Swal.fire({
            title: 'Load a dryer', showCancelButton: true, confirmButtonText: 'Load',
            html: '<div class="text-left small">' +
                '<label class="mb-0">Dryer</label><select id="dDryer" class="swal2-select w-100 mx-0 mt-1 mb-2"><option value="">Select…</option>' +
                dryers.map(function (d) { return '<option value="' + d.id + '">' + esc(d.dryer_code) + (d.capacity_kg ? ' (holds ' + parseFloat(d.capacity_kg).toFixed(0) + ' kg)' : '') + '</option>'; }).join('') + '</select>' +
                '<label class="mb-0">Quantity to load (kg) — up to ' + toLoad.toFixed(3) + '</label><input id="dQty" type="number" step="0.001" min="0.001" class="swal2-input mx-0 mt-1 mb-2 w-100" value="' + toLoad.toFixed(3) + '">' +
                '<label class="mb-0">Loaded by</label><select id="dEmp" class="swal2-select w-100 mx-0 mt-1">' + empOpts() + '</select></div>',
            preConfirm: function () {
                var d = { dryer_id: $('#dDryer').val(), loaded_qty: $('#dQty').val(), loaded_by_employee_id: $('#dEmp').val() };
                if (!d.dryer_id || !d.loaded_by_employee_id) { Swal.showValidationMessage('Choose the dryer and who is loading.'); return false; }
                if (!(parseFloat(d.loaded_qty) > 0)) { Swal.showValidationMessage('Enter a quantity above zero.'); return false; }
                return d;
            }
        }).then(function (r) { if (r.isConfirmed) loadDryer(r.value); });
    });

    function loadDryer(data) {
        $.ajax({
            url: base.replace(/\/$/, '') + '/drying', type: 'POST', data: data, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            success: function (res) {
                Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1200, showConfirmButton: false });
                setTimeout(function () { location.reload(); }, 1300);
            },
            error: function (xhr) {
                if (xhr.responseJSON && xhr.responseJSON.needs_confirm) {
                    Swal.fire({ icon: 'warning', title: 'Above dryer capacity', text: xhr.responseJSON.message, showCancelButton: true, confirmButtonText: 'Load anyway' })
                        .then(function (r) { if (r.isConfirmed) loadDryer($.extend({}, data, { confirm_over_capacity: 1 })); });
                } else { fail(xhr); }
            }
        });
    }

    $('.btn-unload').on('click', function () {
        var id = $(this).data('id'), qty = parseFloat($(this).data('qty'));
        Swal.fire({
            title: 'Unload ' + $(this).data('dryer'), showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Unload',
            html: '<div class="text-left small"><div class="mb-2 text-muted">' + qty.toFixed(3) + ' kg went in.</div>' +
                '<label class="mb-0">Dried fruit out (kg)</label><input id="uQty" type="number" step="0.001" min="0" class="swal2-input mx-0 mt-1 mb-2 w-100">' +
                '<label class="mb-0">Unloaded by</label><select id="uEmp" class="swal2-select w-100 mx-0 mt-1">' + empOpts() + '</select></div>',
            preConfirm: function () {
                var out = parseFloat($('#uQty').val()), emp = $('#uEmp').val();
                if (isNaN(out) || out < 0 || !emp) { Swal.showValidationMessage('Enter the dried quantity and who unloaded.'); return false; }
                if (out > qty + 0.0005) { Swal.showValidationMessage('Dried quantity cannot be more than the ' + qty.toFixed(3) + ' kg loaded.'); return false; }
                return { dried_qty_out: out, unloaded_by_employee_id: emp };
            }
        }).then(function (r) { if (r.isConfirmed) sendTo(@json(url('production/drying')) + '/' + id + '/unload', 'POST', r.value); });
    });

    $('.btn-abort-run').on('click', function () {
        var id = $(this).data('id');
        Swal.fire({
            title: 'Abort this drying run?', text: 'The loaded fruit becomes available to load again.', input: 'textarea', inputLabel: 'Reason',
            showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Abort run',
            inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
        }).then(function (r) { if (r.isConfirmed) sendTo(@json(url('production/drying')) + '/' + id + '/abort', 'POST', { reason: r.value }); });
    });

    $('#btnComplete').on('click', function () {
        Swal.fire({
            title: 'Complete {{ $batch->batch_no }}', showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Complete',
            html: '<div class="text-left small">' +
                '<label class="mb-0">Actual finished quantity (kg)</label><input id="kQty" type="number" step="0.001" min="0.001" class="swal2-input mx-0 mt-1 mb-2 w-100" value="' + suggested.toFixed(3) + '">' +
                '<label class="mb-0">Finished goods location</label><select id="kLoc" class="swal2-select w-100 mx-0 mt-1"><option value="">Select…</option>' +
                locations.map(function (l) { return '<option value="' + l.id + '">' + esc(l.name) + '</option>'; }).join('') + '</select>' +
                (locations.length ? '' : '<div class="text-danger mt-2">No active finished-goods storage location exists. Add one first.</div>') + '</div>',
            preConfirm: function () {
                var d = { actual_finished_qty: $('#kQty').val(), storage_location_id: $('#kLoc').val() };
                if (!(parseFloat(d.actual_finished_qty) > 0) || !d.storage_location_id) { Swal.showValidationMessage('Enter the quantity and choose a location.'); return false; }
                return d;
            }
        }).then(function (r) { if (r.isConfirmed) send('complete', r.value); });
    });
