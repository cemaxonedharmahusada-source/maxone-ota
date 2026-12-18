(function () {
  var weekdayFieldset = document.querySelector('.room-allotment-weekday-fieldset');
  if (!weekdayFieldset) {
    return;
  }

  var presets = {
    all: ['1', '2', '3', '4', '5', '6', '7'],
    weekday: ['1', '2', '3', '4', '5'],
    weekend: ['6', '7']
  };

  weekdayFieldset.addEventListener('click', function (event) {
    var button = event.target.closest('[data-weekday-preset]');
    if (!button || !presets[button.dataset.weekdayPreset]) {
      return;
    }

    var selectedDays = presets[button.dataset.weekdayPreset];
    weekdayFieldset.querySelectorAll('input[name="weekdays[]"]').forEach(function (checkbox) {
      checkbox.checked = selectedDays.indexOf(checkbox.value) !== -1;
    });
  });

  document.querySelectorAll('a[href="#roomAllotmentBulk"]').forEach(function (link) {
    link.addEventListener('click', function () {
      var bulkPanel = document.getElementById('roomAllotmentBulk');
      if (bulkPanel) {
        bulkPanel.open = true;
      }
    });
  });
})();
