(function () {
	'use strict';

	document.querySelectorAll('input[name="show_on"]').forEach(function (radio) {
		radio.addEventListener('change', function () {
			var pageList = document.getElementById('sc-page-list');

			if (pageList) {
				pageList.style.display = this.value === 'selected' ? '' : 'none';
			}
		});
	});

	document.querySelectorAll('.sc-color-reset').forEach(function (button) {
		button.addEventListener('click', function () {
			var colorInput = document.getElementById(this.dataset.target);

			if (colorInput) {
				colorInput.value = this.dataset.default;
			}
		});
	});
}());
