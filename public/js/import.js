/* Bulk import: drives ajax/run.php batch by batch. */
$(function () {
    const $box = $('#bulkinjection-run');
    if (!$box.length) {
        return;
    }
    const url = $box.data('url'), token = $box.data('token'), total = Number($box.data('total'));
    const counts = {}, BATCH = 200; // the server stops each batch after ~3 s of work
    const CAP = 300; // rendered rows; the full log is available as CSV
    const cls = {ok: 'success', warning: 'warning', error: 'danger'};
    let shown = 0, hidden = 0, done = 0, t0 = Date.now(), filter = 'all';

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

    function summary() {
        $('[data-card]').each(function () { $(this).text(counts[$(this).data('card')] || 0); });
    }

    $box.on('click', '[data-filter]', function () {
        filter = $(this).data('filter');
        $box.find('[data-filter]').removeClass('active');
        $(this).addClass('active');
        $('#si-log').toggleClass('si-only-problems', filter === 'problems');
        $('#si-log tr.si-ok').toggleClass('d-none', filter === 'problems');
    });

    function step(offset) {
        $.ajax({url: url, method: 'POST', dataType: 'json', data: {token: token, offset: offset, limit: BATCH}})
            .done(function (res) {
                if (res.fatal) {
                    $('#si-status').html('<span class="text-danger">' + esc(res.fatal).replace(/\n/g, '<br>') + '</span>');
                    return;
                }
                res.rows.forEach(function (r) {
                    counts[r.action] = (counts[r.action] || 0) + 1;
                    done++;
                    const problem = r.status !== 'ok';
                    // problems are always shown; the rest is capped to keep the page light
                    if (!problem && shown >= CAP) { hidden++; return; }
                    shown++;
                    const idLink = r.items_id
                        ? (r.url ? ' <a href="' + esc(r.url) + '" target="_blank">#' + r.items_id + '</a>' : ' #' + r.items_id) : '';
                    $('#si-log').append(
                        '<tr class="' + (problem ? '' : 'si-ok' + (filter === 'problems' ? ' d-none' : '')) + '"><td>' + r.row +
                        '</td><td><span class="badge bg-' + cls[r.status] + '-lt">' + esc(r.status) +
                        '</span></td><td>' + esc(r.action) + idLink + '</td><td>' + esc(r.message) + '</td></tr>'
                    );
                });
                if (hidden) {
                    $('#si-more').removeClass('d-none').text(String($box.data('more')).replace('%d', hidden));
                }
                const n = Math.min(res.next, total);
                $('#si-bar').css('width', (total ? 100 * n / total : 100) + '%');
                const secs = (Date.now() - t0) / 1000, rate = secs > 0 ? done / secs : 0;
                let txt = n + ' / ' + total;
                if (rate > 0 && !res.done) {
                    const left = Math.max(0, Math.round((total - n) / rate));
                    txt += ' · ' + rate.toFixed(0) + ' ' + $box.data('rate') + ' · ~' +
                        (left >= 60 ? Math.floor(left / 60) + 'min ' : '') + (left % 60) + 's ' + $box.data('eta');
                }
                $('#si-status').text(txt);
                summary();
                if (res.done) {
                    const bad = (counts.error || 0) + (counts.skipped || 0);
                    $('#si-bar').addClass(bad ? 'bg-warning' : 'bg-success');
                    $('#si-final').removeClass('d-none').html(bad
                        ? '<i class="ti ti-x text-danger"></i> ' + esc($box.data('ko'))
                        : '<i class="ti ti-check text-success"></i> ' + esc($box.data('ok')));
                    $('#si-actions').removeClass('d-none');
                    if (bad || (counts.error || 0)) {
                        $('#si-errors').removeClass('d-none');
                    }
                } else {
                    step(res.next);
                }
            })
            .fail(function (xhr) {
                // A failed batch is rolled back as a whole: resuming at the same row is safe
                // (unless the server is still finishing it: wait a moment before resuming).
                $('#si-status').html('<span class="text-danger">HTTP ' + xhr.status + ' — ' + esc(xhr.responseText.slice(0, 300)) +
                    '</span> <button type="button" class="btn btn-sm btn-outline-primary ms-2" id="si-resume">' +
                    esc($box.data('resume')) + ' (#' + (offset + 1) + ')</button>');
                $('#si-resume').one('click', function () { $('#si-status').text(offset + ' / ' + total); step(offset); });
            });
    }
    step(0);
});

/* Model mapping / additional information tabs: the "Tables" select drives the "Fields" options. */
function siSelect2(ctx) {
    if (!$.fn.select2) { return; }
    $(ctx).find('select.si-field:not(.select2-hidden-accessible)').select2({width: '100%'});
}
$(document).on('ajaxComplete', function () { siSelect2(document); });
$(function () { siSelect2(document); });

$(document).on('change', '.si-mapping-form .si-table', function () {
    const catalogs = $(this).closest('form').data('catalogs') || {};
    const $row = $(this).closest('tr');
    const $f = $row.find('.si-field');
    const table = $(this).val();
    $f.empty().append('<option value="">-----</option>');
    (catalogs[table] || []).forEach(function (f) {
        $f.append($('<option>').val(f.name).text(f.label));
    });
    if (table !== 'main') { $row.find('.si-key').val('0'); }
    $f.trigger('change.select2');
    $row.toggleClass('si-unmapped', !table);
});
$(document).on('change', '.si-mapping-form .si-field', function () {
    const $t = $(this).closest('tr').find('.si-table');
    if ($(this).val() && !$t.val()) { $t.val('main').trigger('change'); }
});

/* Upload drop zone: show the chosen file and accept drag & drop. */
$(document).on('change', '.si-drop input[type=file]', function () {
    const f = this.files && this.files[0];
    if (f) { $(this).closest('.si-drop').find('.si-drop-name').text(f.name);
             $(this).closest('.si-drop').find('.si-drop-info').text((f.size / 1024).toFixed(0) + ' KB'); }
});
$(document).on('dragover dragenter', '.si-drop', function (e) { e.preventDefault(); $(this).addClass('si-over'); });
$(document).on('dragleave drop', '.si-drop', function () { $(this).removeClass('si-over'); });
$(document).on('drop', '.si-drop', function (e) {
    const dt = e.originalEvent.dataTransfer;
    if (dt && dt.files.length) { e.preventDefault(); $(this).find('input[type=file]')[0].files = dt.files; $(this).find('input[type=file]').trigger('change'); }
});
