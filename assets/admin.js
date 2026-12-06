(function () {
	'use strict';
	var toast = document.getElementById('cc-toast');
	if (toast && toast.classList.contains('is-visible') && toast.textContent.trim()) {
		setTimeout(function () { toast.classList.remove('is-visible'); }, 3500);
	}
})();
