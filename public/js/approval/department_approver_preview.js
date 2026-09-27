(function (window, $) {
  'use strict';

  function bind(container) {
    const $container = $(container);
    const form = $container.closest('form');
    const type = String($container.data('department-approver-type') || '');
    const employeeSelector = String($container.data('employee-selector') || '');
    const fromSelector = String($container.data('from-selector') || '');
    const toSelector = String($container.data('to-selector') || fromSelector);
    const refreshSelector = String($container.data('refresh-selector') || '');
    const route = $container.data('preview-route');
    const $mode = $container.find('[data-approver-mode]');
    const $display = $container.find('[data-approver-display]');
    const $hidden = $container.find('input[name="department_approver_employee_id"]').length
      ? $container.find('input[name="department_approver_employee_id"]')
      : form.find('input[name="department_approver_employee_id"]');

    function setDisplay(value) {
      if ($display.is('input, textarea, select')) {
        $display.val(value);
      } else {
        $display.text(value);
      }
    }

    function refresh() {
      const employeeId = $(employeeSelector).val();
      const from = $(fromSelector).val();
      const to = $(toSelector).val() || from;
      if (!employeeId || !from || !type) {
        $mode.text('');
        setDisplay('Choose an employee to resolve the Department approver.');
        $hidden.val('');
        return;
      }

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
        setDisplay(automatic
          ? `${automatic.name}${automatic.position ? ` — ${automatic.position}` : ''} (${automatic.role_label || 'Department Approver'})`
          : (data.reason === 'NO_PRIMARY_APPROVER_CONFIGURED' ? 'No Primary Department Approver is configured for this Branch and Department.' : 'No eligible configured Department Approver is available.'));
        $hidden.val('');
      }).fail(function (xhr) {
        $hidden.val('');
        $mode.text('UNRESOLVED');
        setDisplay(xhr.responseJSON?.message || 'Unable to resolve the Department approver.');
      });
    }

    const watchedSelectors = [employeeSelector, fromSelector, toSelector, refreshSelector]
      .filter(Boolean)
      .join(',');
    form.on('change', watchedSelectors, refresh);
    refresh();
  }

  $(function () {
    $('[data-department-approver]').each(function () { bind(this); });
  });
})(window, window.jQuery);
