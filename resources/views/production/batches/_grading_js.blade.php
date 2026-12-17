    // ---- Grading ----
    (function () {
        var tolerance = {{ (float) $gradingData['figures']['tolerance'] }};
        var dried = parseFloat($('#gDried').data('v')) || 0;

        function r3(n) { return Math.round(n * 1000) / 1000; }
        function recalc() {
            var total = 0;
            $('#gradeTable tbody tr').each(function () {
                var q = parseFloat($(this).find('.g-qty').val()) || 0;
                total += q;
                $(this).find('.g-pct').text(dried > 0 && q > 0 ? (q / dried * 100).toFixed(1) + '%' : '—');
            });
            total = r3(total);
            var gap = r3(dried - total), gapPct = dried > 0 ? gap / dried * 100 : 0;
            $('#gTotal').text(total.toFixed(3));
            $('#gTotalPct').text((dried > 0 ? total / dried * 100 : 0).toFixed(1) + '%');
            $('#gGap').text(gap.toFixed(3)).toggleClass('text-danger', gap < -0.0005 || gapPct > tolerance);
            $('#gGapPct').text(gapPct.toFixed(1) + '%');
            $('#gOver').toggleClass('d-none', gap >= -0.0005);
            $('#gReasonBox').toggleClass('d-none', !(gapPct > tolerance + 0.00001 && gap > 0));
        }
        $('#gradeTable').on('input', '.g-qty', recalc);
        recalc();

        function payload() {
            var d = { lines: [], graded_by_employee_id: $('#gEmployee').val(), graded_at: $('#gAt').val(), notes: $('#gNotes').val(), unaccounted_reason: $('#gReason').val() };
            $('#gradeTable tbody tr').each(function () {
                d.lines.push({ grade_id: $(this).data('grade'), qty: $(this).find('.g-qty').val(), remarks: $(this).find('.g-remarks').val() });
            });
            return d;
        }

        $('#btnSaveGrading').on('click', function () { send('grading', payload()); });
        $('#btnFinalizeGrading').on('click', function () {
            Swal.fire({
                title: 'Finalize the grading?', icon: 'question', showCancelButton: true, confirmButtonColor: '#28a745', confirmButtonText: 'Finalize',
                text: 'After this the quantities are locked. Only an admin can reopen them, and only until the batch is completed.'
            }).then(function (r) { if (r.isConfirmed) send('grading/finalize', payload()); });
        });

        $('#btnReopenGrading').on('click', function () {
            var id = $(this).data('id');
            Swal.fire({
                title: 'Reopen the grading?', text: 'It goes back to a draft so the quantities can be corrected.', input: 'textarea', inputLabel: 'Reason',
                showCancelButton: true, confirmButtonColor: '#dc3545', confirmButtonText: 'Reopen',
                inputValidator: function (v) { if (!v || v.trim().length < 3) return 'Please give a reason.'; }
            }).then(function (r) { if (r.isConfirmed) sendTo(@json(url('production/gradings')) + '/' + id + '/reopen', 'POST', { reason: r.value }); });
        });
    })();
