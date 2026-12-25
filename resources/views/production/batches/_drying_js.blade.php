    var dryers = @json($drying['dryers']), toLoad = {{ $drying['to_load'] }};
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
    $('.btn-temp').on('click', function () {
    var dryer = $(this).data('dryer-id');
    Swal.fire({
        title: 'Temperature: ' + esc($(this).data('code')), showCancelButton: true, confirmButtonText: 'Save reading',
        html: '<div class="text-left small">' +
            '<label>Temperature (°C)</label><input id="tTemp" type="number" step="0.1" class="swal2-input mx-0 w-100">' +
            '<label>Recorded by</label><select id="tEmp" class="swal2-select w-100 mx-0">' + empOpts() + '</select>' +
            '<label>Note (optional)</label><input id="tNote" type="text" maxlength="500" class="swal2-input mx-0 w-100"></div>',
        preConfirm: function () {
            var t = parseFloat($('#tTemp').val()), e = $('#tEmp').val();
            if (isNaN(t) || !e) { Swal.showValidationMessage('Enter the temperature and who recorded it.'); return false; }
            return { dryer_id: dryer, temperature_c: t, recorded_by_employee_id: e, notes: $('#tNote').val() };
        }
    }).then(function (r) { if (r.isConfirmed) sendTo(@json(route('production.temperature.store')), 'POST', r.value); });
});

var tempOpened = Date.now();
setInterval(function () {
    $('.btn-temp').each(function () {
        var mins = Number($(this).data('minutes')) + (Date.now() - tempOpened) / 60000;
        if (mins >= {{ \App\Services\TemperatureService::OVERDUE_MINUTES }}) $(this).removeClass('btn-outline-danger').addClass('btn-danger');
    });
}, 30000);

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
