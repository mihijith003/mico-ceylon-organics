    // ---- Raw fruit: sorting and issue ----
    (function () {
        var lotsUrl = @json(route('production.batches.raw-lots', $batch->id)), reasons = @json($raw['reasons']), isAdmin = @json($isAdmin);
        var lots = [], remaining = {{ (float) $raw['progress']['remaining'] }};
        var $m = $('#rawModal');

        function n(v) { var x = parseFloat(v); return isNaN(x) ? 0 : x; }
        function r3(v) { return Math.round(v * 1000) / 1000; }
        function rowVals($tr) {
            return { picked: n($tr.find('.f-picked').val()), ripe: n($tr.find('.f-ripe').val()), unripe: n($tr.find('.f-unripe').val()), rotten: n($tr.find('.f-rotten').val()), damaged: n($tr.find('.f-damaged').val()) };
        }

        function renderLots() {
            var $b = $('#lotTable tbody').empty();
            if (!lots.length) { $b.append('<tr><td colspan="11" class="text-center text-danger py-3">There is no usable stock of this fruit (empty, exhausted or expired).</td></tr>'); return; }
            lots.forEach(function (l) {
                var opts = '<option value="">—</option>' + reasons.map(function (r) { return '<option>' + esc(r) + '</option>'; }).join('');
                $b.append('<tr data-id="' + l.id + '" data-bal="' + l.balance + '">' +
                    '<td>' + l.rank + '</td>' +
                    '<td><strong>' + esc(l.batch_no) + '</strong><div class="text-muted" style="font-size:.72rem;">' + esc((l.supplier || '') + ' ' + (l.grn || '')) + ' · ' + esc(l.location) + '</div></td>' +
                    '<td>' + (l.expiry ? esc(l.expiry) : 'No expiry') + '</td>' +
                    '<td class="text-right">' + l.balance.toFixed(3) + '</td>' +
                    ['picked', 'ripe', 'unripe', 'rotten', 'damaged'].map(function (f) {
                        return '<td><input type="number" step="0.001" min="0" class="form-control form-control-sm text-right f-' + f + '"></td>';
                    }).join('') +
                    '<td><select class="form-control form-control-sm f-reason" disabled>' + opts + '</select></td>' +
                    '<td><input type="text" maxlength="500" class="form-control form-control-sm f-notes"></td></tr>');
            });
            check();
        }

        // Picked follows the sum until the user types in it themselves.
        $('#lotTable').on('input', '.f-picked', function () { $(this).data('manual', true); check(); });
        $('#lotTable').on('input', '.f-ripe, .f-unripe, .f-rotten, .f-damaged, .f-reason, .f-notes', function () {
            var $tr = $(this).closest('tr'), v = rowVals($tr), $p = $tr.find('.f-picked');
            if (!$p.data('manual')) { var sum = r3(v.ripe + v.unripe + v.rotten + v.damaged); $p.val(sum > 0 ? sum : ''); }
            check();
        });

        function check() {
            var ripeTotal = 0, picks = {}, problems = [];
            $('#lotTable tbody tr[data-id]').each(function () {
                var $tr = $(this), v = rowVals($tr), bal = n($tr.data('bal')), sum = r3(v.ripe + v.unripe + v.rotten + v.damaged);
                ripeTotal += v.ripe; picks[$tr.data('id')] = v.picked;
                var waste = r3(v.rotten + v.damaged);
                $tr.find('.f-reason').prop('disabled', waste <= 0);
                var bad = (v.picked > 0 || sum > 0) && (Math.abs(v.picked - sum) > 0.0005 || v.picked > bal + 0.0005);
                $tr.toggleClass('table-danger', bad);
            });
            ripeTotal = r3(ripeTotal);
            $('#rRipe').text(ripeTotal.toFixed(3));
            $('#rAfter').text(Math.max(0, r3(remaining - ripeTotal)).toFixed(3));
            $('#rOverrideBox').toggleClass('d-none', ripeTotal <= remaining + 0.0005);

            // Oldest stock first: warn when a lot is used while an older one still has fruit.
            var older = [], warn = [];
            lots.forEach(function (l) {
                var p = n(picks[l.id]);
                if (p > 0.0005 && older.length) warn.push(l.batch_no + ' is being used while older stock ' + older.map(function (o) { return o.no + ' (' + o.left.toFixed(3) + ' kg)'; }).join(', ') + ' still has fruit.');
                var left = r3(l.balance - p);
                if (left > 0.0005) older.push({ no: l.batch_no, left: left });
            });
            $('#rFefo').toggleClass('d-none', !warn.length).html('<i class="fas fa-exclamation-triangle mr-1"></i><strong>Not the oldest stock first.</strong> ' + warn.map(esc).join(' '));
        }

        $('#btnIssueRound').on('click', function () {
            $('#rError').addClass('d-none');
            $('#lotTable tbody').html('<tr><td colspan="11" class="text-center text-muted py-3">Loading lots…</td></tr>');
            $m.modal('show');
            $.get(lotsUrl, function (res) {
                lots = res.lots; remaining = res.progress.remaining;
                $('#rDone').text(res.progress.ripe.toFixed(3)); $('#rLeft').text(res.progress.remaining.toFixed(3));
                renderLots();
            });
        });

        $('#btnConfirmRound').on('click', function () {
            var d = { sorted_by_employee_id: $('#rSorter').val(), override_reason: $('#rOverride').val(), lines: [] };
            $('#lotTable tbody tr[data-id]').each(function () {
                var $tr = $(this), v = rowVals($tr);
                if (v.picked <= 0 && v.ripe <= 0 && v.unripe <= 0 && v.rotten <= 0 && v.damaged <= 0) return;
                d.lines.push({ stock_batch_id: $tr.data('id'), picked: v.picked, ripe: v.ripe, unripe: v.unripe, rotten: v.rotten, damaged: v.damaged,
                    waste_reason: $tr.find('.f-reason').val(), notes: $tr.find('.f-notes').val() });
            });
            if (!d.lines.length) { $('#rError').removeClass('d-none').text('Enter the quantities for at least one lot.'); return; }
            $.ajax({
                url: base + '/issue-raw', type: 'POST', data: d, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                success: function (res) {
                    $m.modal('hide');
                    Swal.fire({ icon: res.warnings && res.warnings.length ? 'warning' : 'success', title: 'Recorded', text: res.message });
                    setTimeout(function () { location.reload(); }, 2200);
                },
                error: function (xhr) {
                    var e = xhr.responseJSON && xhr.responseJSON.errors;
                    $('#rError').removeClass('d-none').text(e ? Object.values(e)[0][0] : ((xhr.responseJSON && xhr.responseJSON.message) || 'Request failed.'));
                }
            });
        });

        $('#btnCloseShort').on('click', function () {
            Swal.fire({
                title: 'Close the issue short?', text: 'Stop with the ripe fruit accepted so far. Cutting can then start.', input: 'textarea', inputLabel: 'Reason',
                showCancelButton: true, confirmButtonColor: '#f0ad4e', confirmButtonText: 'Close short',
                inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
            }).then(function (r) { if (r.isConfirmed) send('issue-raw/close-short', { reason: r.value }); });
        });
    })();
