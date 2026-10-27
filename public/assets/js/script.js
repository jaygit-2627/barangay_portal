document.addEventListener('DOMContentLoaded', function () {
  // Confirm before destructive admin actions
  document.querySelectorAll('.confirm-action').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!confirm(el.dataset.confirm || 'Are you sure?')) {
        e.preventDefault();
      }
    });
  });

  // Prevent booking dates in the past
  var now = new Date();
  var today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
  document.querySelectorAll('input[name="booking_date"]').forEach(function (el) {
    el.setAttribute('min', today);
  });
});
