(function () {
	'use strict';

	var settings = window.ajsbContactForm || {};
	var i18n = settings.i18n || {};

	function rows(form, selector) {
		return Array.prototype.slice.call(form.querySelectorAll(selector || '.ajsb-cf-row[data-field]'));
	}

	function fieldElements(form, name) {
		return Array.prototype.slice.call(form.querySelectorAll('[name="ajsb_cf[' + name + ']"], [name="ajsb_cf[' + name + '][]"], [name="ajsb_cf_files[' + name + '][]"]'));
	}

	function fieldValue(form, name) {
		var elements = fieldElements(form, name);
		var values = [];
		elements.forEach(function (el) {
			if (el.type === 'checkbox' || el.type === 'radio') {
				if (el.checked) {
					values.push(el.value);
				}
			} else if (el.type === 'file') {
				if (el.files && el.files.length) {
					Array.prototype.forEach.call(el.files, function (file) {
						values.push(file.name);
					});
				}
			} else if (el.value) {
				values.push(el.value);
			}
		});
		return values;
	}

	function isEmpty(value) {
		if (Array.isArray(value)) {
			return value.length === 0 || value.every(function (item) { return String(item).trim() === ''; });
		}
		return String(value || '').trim() === '';
	}

	function validateRow(form, row) {
		var name = row.getAttribute('data-field');
		if (!name || row.style.display === 'none') {
			return '';
		}
		var value = fieldValue(form, name);
		var required = row.getAttribute('data-required') === '1' || row.classList.contains('ajsb-cf-required');
		var type = row.getAttribute('data-type');

		if (required && isEmpty(value)) {
			return i18n.required || 'Please fill out this field.';
		}
		if (isEmpty(value)) {
			return '';
		}
		if (type === 'email') {
			var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
			if (!re.test(String(value[0]))) {
				return i18n.email || 'Please enter a valid email address.';
			}
		}
		return '';
	}

	function clearErrors(form) {
		rows(form).forEach(function (row) {
			row.classList.remove('ajsb-cf-has-error');
			var error = row.querySelector('.ajsb-cf-error');
			if (error) {
				error.textContent = '';
			}
		});
	}

	function applyErrors(form, errors) {
		clearErrors(form);
		var first = null;
		Object.keys(errors || {}).forEach(function (name) {
			var row = form.querySelector('.ajsb-cf-row[data-field="' + name + '"]');
			if (!row) {
				return;
			}
			row.classList.add('ajsb-cf-has-error');
			var error = row.querySelector('.ajsb-cf-error');
			if (error) {
				error.textContent = errors[name];
			}
			if (!first) {
				first = row;
			}
		});
		if (first) {
			var input = first.querySelector('input, select, textarea');
			if (input) {
				input.focus();
			}
		}
	}

	function validate(form) {
		var errors = {};
		rows(form).forEach(function (row) {
			var message = validateRow(form, row);
			if (message) {
				errors[row.getAttribute('data-field')] = message;
			}
		});
		applyErrors(form, errors);
		return errors;
	}

	function evaluateRule(form, rule) {
		if (!rule || !rule.field) {
			return false;
		}
		var value = fieldValue(form, rule.field);
		var first = value.length ? String(value[0]) : '';
		var expected = String(rule.value == null ? '' : rule.value);
		switch (rule.operator) {
			case 'not_equals': return first !== expected;
			case 'contains': return first.indexOf(expected) !== -1;
			case 'empty': return value.length === 0 || first === '';
			case 'not_empty': return value.length > 0 && first !== '';
			case 'greater': return parseFloat(first) > parseFloat(expected);
			case 'less': return parseFloat(first) < parseFloat(expected);
			case 'equals':
			default: return first === expected;
		}
	}

	function applyConditions(form, config) {
		if (!config.conditions || !config.conditions.length) {
			return;
		}

		rows(form).forEach(function (row) {
			row.style.display = '';
			var required = row.getAttribute('data-required') === '1';
			row.querySelectorAll('input, select, textarea').forEach(function (el) {
				if (required) {
					el.setAttribute('required', 'required');
				}
			});
		});

		config.conditions.forEach(function (rule) {
			var matched = evaluateRule(form, rule);
			var targets = Array.isArray(rule.targets) ? rule.targets : [];
			targets.forEach(function (target) {
				if (!target) {
					return;
				}
				var row = form.querySelector('.ajsb-cf-row[data-field="' + target + '"]');
				if (!row) {
					return;
				}
				if (matched && rule.action === 'show') {
					row.style.display = '';
				} else if (matched && rule.action === 'hide') {
					row.style.display = 'none';
				} else if (matched && rule.action === 'require') {
					row.classList.add('ajsb-cf-required');
					row.setAttribute('data-required', '1');
					row.querySelectorAll('input, select, textarea').forEach(function (el) {
						el.setAttribute('required', 'required');
					});
				}
			});
		});
	}

	function initSteps(form, config) {
		var steps = Array.prototype.slice.call(form.querySelectorAll('.ajsb-cf-step'));
		if (!steps.length) {
			return;
		}
		var current = 0;
		var progress = form.querySelector('.ajsb-cf-progress-bar');

		function show(index) {
			current = Math.max(0, Math.min(index, steps.length - 1));
			steps.forEach(function (step, i) {
				step.classList.toggle('is-active', i === current);
				step.style.display = i === current ? '' : 'none';
			});
			if (progress) {
				progress.style.width = ((current + 1) / steps.length * 100) + '%';
			}
		}

		form.querySelectorAll('.ajsb-cf-next').forEach(function (button) {
			button.addEventListener('click', function () {
				var errors = {};
				rows(steps[current]).forEach(function (row) {
					var message = validateRow(form, row);
					if (message) {
						errors[row.getAttribute('data-field')] = message;
					}
				});
				applyErrors(form, errors);
				if (Object.keys(errors).length === 0) {
					show(current + 1);
				}
			});
		});

		form.querySelectorAll('.ajsb-cf-prev').forEach(function (button) {
			button.addEventListener('click', function () {
				show(current - 1);
			});
		});

		show(0);
	}

	function setResponse(form, message, type) {
		var response = form.querySelector('.ajsb-cf-response');
		if (!response) {
			return;
		}
		response.className = 'ajsb-cf-response' + (type ? ' is-' + type : '');
		response.textContent = message || '';
	}

	function getRecaptchaToken() {
		var recaptcha = settings.recaptcha || {};
		if (!recaptcha.enabled || recaptcha.type !== 'v3' || !window.grecaptcha || !recaptcha.siteKey) {
			return Promise.resolve('');
		}
		return new Promise(function (resolve) {
			window.grecaptcha.ready(function () {
				window.grecaptcha.execute(recaptcha.siteKey, { action: 'ajsb_cf_submit' }).then(resolve).catch(function () { resolve(''); });
			});
		});
	}

	function submitAjax(form, wrapper, config) {
		var data = new FormData(form);
		var button = form.querySelector('button[type="submit"], input[type="submit"]');
		var original = button ? button.textContent : '';

		setResponse(form, '', '');
		form.dispatchEvent(new CustomEvent('ajsbcfbeforesubmit', { bubbles: true }));

		getRecaptchaToken().then(function (token) {
			if (token) {
				data.append('g-recaptcha-response', token);
			}
			if (button) {
				button.disabled = true;
				button.textContent = i18n.submitting || 'Sending…';
			}

			fetch(settings.ajaxUrl || '/wp-admin/admin-ajax.php', {
				method: 'POST',
				body: data,
				credentials: 'same-origin'
			})
				.then(function (response) { return response.json(); })
				.then(function (result) {
					if (button) {
						button.disabled = false;
						button.textContent = original;
					}
					if (result && result.success) {
						setResponse(form, result.message, 'success');
						form.dispatchEvent(new CustomEvent('ajsbcfsuccess', { bubbles: true, detail: result }));
						form.reset();
						clearErrors(form);
						var conditions = config.conditions || [];
						if (conditions.length) {
							applyConditions(form, config);
						}
						if (result.redirect) {
							window.location.href = result.redirect;
						}
					} else {
						setResponse(form, result && result.message ? result.message : (i18n.error || 'Something went wrong.'), 'error');
						applyErrors(form, result && result.errors ? result.errors : {});
						form.dispatchEvent(new CustomEvent('ajsbcferror', { bubbles: true, detail: result }));
					}
				})
				.catch(function () {
					if (button) {
						button.disabled = false;
						button.textContent = original;
					}
					setResponse(form, i18n.error || 'Something went wrong.', 'error');
				});
		});
	}

	function init() {
		document.querySelectorAll('.ajsb-cf').forEach(function (wrapper) {
			var form = wrapper.querySelector('form.ajsb-cf-form');
			if (!form || wrapper.classList.contains('ajsb-cf-initialized')) {
				return;
			}
			wrapper.classList.remove('no-js');
			wrapper.classList.add('js', 'ajsb-cf-initialized');

			var config = {};
			try {
				config = JSON.parse(wrapper.getAttribute('data-config') || '{}');
			} catch (e) {
				config = {};
			}

			initSteps(form, config);
			applyConditions(form, config);

			form.addEventListener('input', function () {
				applyConditions(form, config);
			});
			form.addEventListener('change', function () {
				applyConditions(form, config);
			});

			form.addEventListener('submit', function (event) {
				var errors = validate(form);
				if (Object.keys(errors).length) {
					event.preventDefault();
					setResponse(form, i18n.required || 'Please check the highlighted fields.', 'error');
					return;
				}
				if (config.ajax) {
					event.preventDefault();
					submitAjax(form, wrapper, config);
				}
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
