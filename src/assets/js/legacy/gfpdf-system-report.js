import '../../scss/gfpdf-system-report.scss';

/**
 * Gravity PDF System Report
 * Folds each table with a fold button, and opens it again when the page is opened at one of its rows
 *
 * @since 6.19.0
 */

const fold = (button, folded) => {
	button.closest('table').classList.toggle('gfpdf-report-folded', folded);
	button.setAttribute('aria-expanded', folded ? 'false' : 'true');
	button.textContent = folded ? button.dataset.show : button.dataset.hide;
};

const openAtHash = () => {
	let id = window.location.hash.slice(1);
	try {
		id = decodeURIComponent(id);
	} catch (e) {}

	const target = id !== '' ? document.getElementById(id) : null;
	const table = target ? target.closest('table.gfpdf-report-folded') : null;

	if (table) {
		fold(table.querySelector('.gfpdf-report-fold'), false);
		target.scrollIntoView();
	}
};

document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll('.gfpdf-report-fold').forEach((button) => {
		button.hidden = false;
		fold(button, true);

		button.addEventListener('click', () => {
			fold(button, button.getAttribute('aria-expanded') === 'true');
		});
	});

	openAtHash();
});

window.addEventListener('hashchange', openAtHash);
