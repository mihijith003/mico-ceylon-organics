    var employees = @json($cutting['employees']), shapes = @json($cutting['shapes']), rawLeft = {{ $cutting['left'] }};
    function esc(s) { return $('<div>').text(s).html(); }
    function opts(list, blank) {
        return (blank ? '<option value="">' + blank + '</option>' : '<option value="">Select…</option>') +
            list.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + (x.designation ? ' (' + esc(x.designation.replace('_', ' ')) + ')' : '') + '</option>'; }).join('');
    }

    $('#btnStartCut').on('click', function () {
        Swal.fire({
            title: 'Start cutting', showCancelButton: true, confirmButtonText: 'Start',
            html: '<div class="text-left small">' +
                '<label class="mb-0">Cut shape</label><select id="cShape" class="swal2-select w-100 mx-0 mt-1 mb-2">' + opts(shapes) + '</select>' +
                '<label class="mb-0">Cutter</label><select id="cCutter" class="swal2-select w-100 mx-0 mt-1 mb-2">' + opts(employees) + '</select>' +
                '<label class="mb-0">Peeler (optional)</label><select id="cPeeler" class="swal2-select w-100 mx-0 mt-1 mb-2">' + opts(employees, 'None') + '</select>' +
                '<label class="mb-0">Raw fruit going in (kg) — up to ' + rawLeft.toFixed(3) + '</label><input id="cQty" type="number" step="0.001" min="0.001" class="swal2-input mx-0 mt-1 w-100" value="' + rawLeft.toFixed(3) + '"></div>',
            preConfirm: function () {
                var d = { cut_shape_id: $('#cShape').val(), cutter_employee_id: $('#cCutter').val(), peeler_employee_id: $('#cPeeler').val(), qty_in: $('#cQty').val() };
                if (!d.cut_shape_id || !d.cutter_employee_id) { Swal.showValidationMessage('Choose the shape and the cutter.'); return false; }
                if (!(parseFloat(d.qty_in) > 0)) { Swal.showValidationMessage('Enter a quantity above zero.'); return false; }
                return d;
            }
        }).then(function (r) { if (r.isConfirmed) send('cutting', r.value); });
    });

    $('.btn-finish-cut').on('click', function () {
        var id = $(this).data('id'), qin = parseFloat($(this).data('in'));
        Swal.fire({
            title: 'Finish cutting', showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Finish',
            html: '<div class="text-left small"><div class="mb-2 text-muted">' + qin.toFixed(3) + ' kg went in.</div>' +
                '<label class="mb-0">Cut fruit out (kg)</label><input id="fOut" type="number" step="0.001" min="0" class="swal2-input mx-0 mt-1 mb-2 w-100">' +
                '<label class="mb-0">Waste: peel, seeds, rotten (kg)</label><input id="fWaste" type="number" step="0.001" min="0" class="swal2-input mx-0 mt-1 w-100"></div>',
            preConfirm: function () {
                var out = parseFloat($('#fOut').val()), waste = parseFloat($('#fWaste').val());
                if (isNaN(out) || isNaN(waste) || out < 0 || waste < 0) { Swal.showValidationMessage('Enter both quantities (0 or more).'); return false; }
                if (out + waste > qin + 0.0005) { Swal.showValidationMessage('Cut plus waste is more than the ' + qin.toFixed(3) + ' kg that went in.'); return false; }
                return { qty_out: out, waste_qty: waste };
            }
        }).then(function (r) { if (r.isConfirmed) sendTo(@json(url('production/cutting')) + '/' + id + '/finish', 'POST', r.value); });
    });

    $('.btn-fix-cut').on('click', function () {
        var b = $(this), id = b.data('id'), hasEnd = !!b.data('end');
        Swal.fire({
            title: 'Correct cutting times', showCancelButton: true, confirmButtonText: 'Save',
            html: '<div class="text-left small"><label class="mb-0">Started</label><input id="xStart" type="datetime-local" class="swal2-input mx-0 mt-1 mb-2 w-100" value="' + b.data('start') + '">' +
                (hasEnd ? '<label class="mb-0">Ended</label><input id="xEnd" type="datetime-local" class="swal2-input mx-0 mt-1 mb-2 w-100" value="' + b.data('end') + '">' : '') +
                '<label class="mb-0">Reason</label><textarea id="xReason" class="swal2-textarea mx-0 mt-1 w-100" maxlength="1000"></textarea></div>',
            preConfirm: function () {
                var reason = $('#xReason').val().trim();
                if (reason.length < 3) { Swal.showValidationMessage('Please give a reason.'); return false; }
                return { started_at: $('#xStart').val(), ended_at: hasEnd ? $('#xEnd').val() : '', reason: reason };
            }
        }).then(function (r) { if (r.isConfirmed) sendTo(@json(url('production/cutting')) + '/' + id + '/times', 'PUT', r.value); });
    });
