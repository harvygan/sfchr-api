(function (window, $) {
  'use strict';

  function bind(container) {
    const $container = $(container);
    const form = $container.closest('form');
    const type = String($container.data('department-approver-type') || '');
    const employeeSelector = String($container.data('employee-selector') || '');
    const fromSelector = String($container.data('from-selector') || '');
    const toSelector = String($container.data('to-selector') || fromSelector);
    const route = $container.data('preview-route');
    const $mode = $container.find('[data-approver-mode]');
    const $display = $container.find('[data-approver-display]');
    const $select = $container.find('[data-approver-fallback]');
    const $hidden = $container.find('input[name="department_approver_employee_id"]').length
      ? $container.find('input[name="department_approver_employee_id"]')
      : form.find('input[name="department_approver_employee_id"]');

    function refresh() {
      const employeeId = $(employeeSelector).val();
      const from = $(fromSelector).val();
      const to = $(toSelector).val() || from;
      if (!employeeId || !from || !type) return;

      $.post(route, {
        _token: $('meta[name="csrf-token"]').attr('content'),
        employee_id: employeeId,
        filing_type: type,
        from: from,
        to: to
      }).done(function (response) {
        const data = response.data || {};
        $mode.text(data.mode || '');
        const automatic = data.automatic_approver;
        $display.text(automatic ? `${automatic.name} (${automatic.type === 'substitute' ? 'Substitute Head' : 'Department Head'})` : 'Select an available Department Head');
        $select.empty().append('<option value="">Select an available Department Head</option>');
        (data.fallback_candidates || []).forEach(function (candidate) {
          $select.append($('<option>', { value: candidate.employee_id, text: `${candidate.name}${candidate.employee_number ? ` (${candidate.employee_number})` : ''}` }));
        });
        const manual = data.mode === 'MANUAL_DEPARTMENT_HEAD_REQUIRED';
        $select.toggle(manual).prop('required', manual);
        if (!manual) {
          $hidden.val('');
          $select.val('');
        }
      }).fail(function (xhr) {
        $hidden.val('');
        $select.empty().hide().prop('required', false);
        $mode.text('UNRESOLVED');
        $display.text(xhr.responseJSON?.message || 'Unable to resolve the Department approver.');
      });
    }

    $select.on('change', function () { $hidden.val($(this).val() || ''); });
    form.on('change', `${employeeSelector},${fromSelector},${toSelector}`, refresh);
    refresh();
  }

  $(function () {
    $('[data-department-approver]').each(function () { bind(this); });
  });
})(window, window.jQuery);
