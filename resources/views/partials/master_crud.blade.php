{{-- Table + add/edit modal behaviour shared by the production masters.
     Expects: $base (URL), $columns (data keys), $noun. Form field names must match the model attributes. --}}
@push('scripts')
<script>
$(function () {
    var base = @json($base), noun = @json($noun);
    var headers = { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') };
    var $modal = $('#masterModal'), $form = $('#masterForm'), $errors = $('#masterErrors'), editing = null;

    var table = $('#masterTable').DataTable({
        processing: true, serverSide: true, ordering: false,
        ajax: { url: base + '/data', type: 'POST', headers: headers },
        columns: @json($columns).map(function (c) {
            return { data: c, className: c === 'actions' ? 'text-right' : '' };
        })
    });

    function open(record) {
        editing = record ? record.id : null;
        $form[0].reset();
        $errors.addClass('d-none').empty();
        $form.find('select[name="status"]').prop('disabled', false);
        if (record) {
            $form.find('[name]').each(function () {
                var value = record[this.name];
                if (value !== undefined) $(this).val(value);
            });
            // A loaded dryer cannot change state by hand.
            if (record.status === 'in_use') $form.find('select[name="status"]').val('').prop('disabled', true);
        }
        $modal.find('.modal-title').text((record ? 'Edit ' : 'New ') + noun);
        $modal.modal('show');
    }

    function failure(xhr) {
        return xhr.responseJSON?.errors
            ? Object.values(xhr.responseJSON.errors).map(function (m) { return m[0]; })
            : [xhr.responseJSON?.message || 'Something went wrong.'];
    }

    $('#btnAdd').on('click', function () { open(null); });
    $(document).on('click', '.btn-edit', function () {
        $.get(base + '/' + $(this).data('id') + '/edit-data', open);
    });

    $form.on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: editing ? base + '/' + editing : base,
            type: editing ? 'PUT' : 'POST',
            headers: headers,
            data: $form.serialize(),
            success: function (res) {
                $modal.modal('hide');
                table.draw(false);
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1500, showConfirmButton: false });
            },
            error: function (xhr) {
                $errors.empty().removeClass('d-none');
                failure(xhr).forEach(function (m) { $errors.append($('<div>').text(m)); });
            }
        });
    });

    $(document).on('click', '.btn-toggle', function () {
        var id = $(this).data('id');
        Swal.fire({ title: 'Change status?', icon: 'question', showCancelButton: true, confirmButtonColor: '#17a2b8', confirmButtonText: 'Yes' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.ajax({
                url: base + '/' + id + '/toggle', type: 'POST', headers: headers,
                success: function (res) {
                    table.draw(false);
                    Swal.fire({ icon: 'success', title: 'Done', text: res.message, timer: 1500, showConfirmButton: false });
                },
                error: function (xhr) {
                    Swal.fire({ icon: 'error', title: 'Not changed', text: failure(xhr).join(' ') });
                }
            });
        });
    });
});
</script>
@endpush
