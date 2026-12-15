(function () {
	'use strict';

	var config = window.ajsbContactFormAdmin || {};

	function insertTag(button) {
		var textarea = document.getElementById('ajsb_cf_form');
		if (!textarea) {
			return;
		}
		var tag = button.getAttribute('data-tag') || '';
		var start = textarea.selectionStart;
		var end = textarea.selectionEnd;
		var before = textarea.value.substring(0, start);
		var after = textarea.value.substring(end);
		var separator = before && !/\s$/.test(before) ? '\n' : '';
		textarea.value = before + separator + tag + '\n' + after;
		textarea.focus();
		textarea.selectionStart = textarea.selectionEnd = (before + separator + tag + '\n').length;
		textarea.dispatchEvent(new Event('change', { bubbles: true }));
	}

	document.querySelectorAll('.ajsb-cf-tag-button').forEach(function (button) {
		button.addEventListener('click', function () {
			insertTag(button);
		});
	});

	document.querySelectorAll('.ajsb-cf-copy').forEach(function (code) {
		code.style.cursor = 'copy';
		code.addEventListener('click', function () {
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(code.textContent.trim()).then(function () {
					code.setAttribute('title', config.copyLabel || 'Copied');
				});
			}
		});
	});

	function clearRow(row) {
		row.querySelectorAll('input').forEach(function (input) {
			if (input.type === 'checkbox') {
				input.checked = false;
			} else {
				input.value = '';
			}
		});
		row.querySelectorAll('select').forEach(function (select) {
			if (select.options.length) {
				select.selectedIndex = 0;
			}
		});
	}

	document.querySelectorAll('.ajsb-cf-add-row').forEach(function (button) {
		button.addEventListener('click', function () {
			var group = button.getAttribute('data-group');
			var table = document.querySelector('.ajsb-cf-repeatable[data-group="' + group + '"]');
			if (!table) {
				return;
			}
			var tbody = table.querySelector('tbody');
			var rows = tbody.querySelectorAll('tr.ajsb-cf-row');
			if (!rows.length) {
				return;
			}
			var index = rows.length;
			var html = rows[rows.length - 1].outerHTML.replace(/\[\d+\]/g, '[' + index + ']');
			tbody.insertAdjacentHTML('beforeend', html);
			clearRow(tbody.querySelectorAll('tr.ajsb-cf-row')[index]);
		});
	});

	document.addEventListener('click', function (event) {
		var target = event.target;
		if (target && target.classList && target.classList.contains('ajsb-cf-remove-row')) {
			var row = target.closest('tr');
			if (row) {
				var tbody = row.parentNode;
				row.remove();
				if (!tbody.querySelector('tr.ajsb-cf-row')) {
					var table = tbody.closest('.ajsb-cf-repeatable');
					if (table) {
						var group = table.getAttribute('data-group');
						var add = document.querySelector('.ajsb-cf-add-row[data-group="' + group + '"]');
						if (add) {
							add.click();
						}
					}
				}
			}
		}
	});

	/* ------------------------------------------------------------------
	 * Visual grid layout builder
	 * ------------------------------------------------------------------ */

	var gridBuilder = document.querySelector('.ajsb-cf-grid-builder');

	function fieldsFromBuilder(builder) {
		try {
			return JSON.parse(builder.getAttribute('data-fields') || '[]');
		} catch (error) {
			return [];
		}
	}

	function selectedNames(select) {
		return Array.prototype.slice.call(select.selectedOptions || [])
			.map(function (option) {
				return option.value;
			})
			.filter(function (value) {
				return !!value;
			});
	}

	function currentColumns(row) {
		var select = row.querySelector('.ajsb-cf-grid-columns');
		var count = parseInt(select ? select.value : '1', 10) || 1;
		return Math.max(1, Math.min(4, count));
	}

	function selections(row) {
		return Array.prototype.slice.call(row.querySelectorAll('.ajsb-cf-grid-col-editor select')).map(selectedNames);
	}

	function buildColumn(builder, rowIndex, columnIndex, selected) {
		var wrap = document.createElement('div');
		wrap.className = 'ajsb-cf-grid-col-editor';
		wrap.setAttribute('data-column', String(columnIndex));

		var label = document.createElement('label');
		label.textContent = (config.columnLabel || 'Column') + ' ' + (columnIndex + 1);

		var select = document.createElement('select');
		select.multiple = true;
		select.size = 5;
		select.name = 'ajsb_cf[layout][rows][' + rowIndex + '][fields][' + columnIndex + '][]';

		fieldsFromBuilder(builder).forEach(function (field) {
			var option = document.createElement('option');
			option.value = field.name;
			option.textContent = field.label + ' (' + field.name + ')';
			if (selected.indexOf(field.name) !== -1) {
				option.selected = true;
			}
			select.appendChild(option);
		});

		wrap.appendChild(label);
		wrap.appendChild(select);
		return wrap;
	}

	function labelFor(builder, name) {
		var found = fieldsFromBuilder(builder).filter(function (field) {
			return field.name === name;
		});
		return found.length ? found[0].label : name;
	}

	function updatePreview(builder) {
		var preview = builder.querySelector('.ajsb-cf-grid-preview');
		if (!preview) {
			return;
		}

		var rows = Array.prototype.slice.call(builder.querySelectorAll('.ajsb-cf-grid-rows > .ajsb-cf-grid-row-editor'));
		preview.innerHTML = '';

		if (!rows.length) {
			preview.textContent = config.noRows || 'No rows yet.';
			return;
		}

		rows.forEach(function (row) {
			var columns = currentColumns(row);
			var selected = selections(row);
			var previewRow = document.createElement('div');
			previewRow.className = 'ajsb-cf-grid-preview-row ajsb-cf-grid-cols-' + columns;

			for (var index = 0; index < columns; index++) {
				var names = selected[index] || [];
				var column = document.createElement('div');
				column.className = 'ajsb-cf-grid-preview-col';

				if (!names.length) {
					column.textContent = config.emptyColumn || 'Empty column';
				} else {
					names.forEach(function (name) {
						var chip = document.createElement('span');
						chip.className = 'ajsb-cf-grid-preview-chip';
						chip.textContent = labelFor(builder, name);
						column.appendChild(chip);
					});
				}

				previewRow.appendChild(column);
			}

			preview.appendChild(previewRow);
		});
	}

	function renderColumns(row, builder, preselected) {
		var container = row.querySelector('.ajsb-cf-grid-cols');
		if (!container) {
			return;
		}

		var columns = currentColumns(row);
		var saved = preselected || selections(row);
		var rowIndex = parseInt(row.getAttribute('data-index'), 10) || 0;

		container.innerHTML = '';
		for (var index = 0; index < columns; index++) {
			container.appendChild(buildColumn(builder, rowIndex, index, saved[index] || []));
		}

		updatePreview(builder);
	}

	function updateRowNames(row, index) {
		row.setAttribute('data-index', String(index));

		var title = row.querySelector('.ajsb-cf-grid-row-title');
		if (title) {
			title.textContent = (config.rowLabel || 'Row') + ' ' + (index + 1);
		}

		row.querySelectorAll('[name]').forEach(function (element) {
			element.name = element.name.replace(/\[rows\]\[\d+\]/, '[rows][' + index + ']');
		});
	}

	function updateMoveButtons(builder) {
		var rows = Array.prototype.slice.call(builder.querySelectorAll('.ajsb-cf-grid-rows > .ajsb-cf-grid-row-editor'));
		rows.forEach(function (row, index) {
			var up = row.querySelector('.ajsb-cf-grid-move-up');
			var down = row.querySelector('.ajsb-cf-grid-move-down');
			if (up) {
				up.disabled = index === 0;
			}
			if (down) {
				down.disabled = index === rows.length - 1;
			}
		});
	}

	function reindexRows(builder) {
		var rows = Array.prototype.slice.call(builder.querySelectorAll('.ajsb-cf-grid-rows > .ajsb-cf-grid-row-editor'));
		rows.forEach(function (row, index) {
			updateRowNames(row, index);
		});
		updateMoveButtons(builder);
		updatePreview(builder);
	}

	function addRow(builder, columns, preselected) {
		var container = builder.querySelector('.ajsb-cf-grid-rows');
		var template = builder.querySelector('.ajsb-cf-grid-row-template');
		if (!container || !template || !template.content) {
			return null;
		}

		var empty = container.querySelector('.ajsb-cf-grid-empty');
		if (empty) {
			empty.remove();
		}

		var fragment = template.content.cloneNode(true);
		var row = fragment.querySelector('.ajsb-cf-grid-row-editor');
		if (!row) {
			return null;
		}

		var index = container.querySelectorAll('.ajsb-cf-grid-row-editor').length;
		row.innerHTML = row.innerHTML.replace(/__INDEX__/g, String(index));
		row.setAttribute('data-index', String(index));

		var columnSelect = row.querySelector('.ajsb-cf-grid-columns');
		if (columnSelect && columns) {
			columnSelect.value = String(columns);
		}

		container.appendChild(fragment);
		row = container.querySelectorAll('.ajsb-cf-grid-row-editor')[index];

		renderColumns(row, builder, preselected || []);
		reindexRows(builder);
		return row;
	}

	function autoFill(builder) {
		var fields = fieldsFromBuilder(builder).filter(function (field) {
			return !!field.name;
		});
		if (!fields.length) {
			return;
		}

		var container = builder.querySelector('.ajsb-cf-grid-rows');
		Array.prototype.slice.call(container.querySelectorAll('.ajsb-cf-grid-row-editor')).forEach(function (row) {
			row.remove();
		});

		var columns = fields.length > 1 ? 2 : 1;
		for (var index = 0; index < fields.length; index += columns) {
			var row = addRow(builder, columns);
			var selects = row ? row.querySelectorAll('.ajsb-cf-grid-col-editor select') : [];
			for (var column = 0; column < columns && selects[column]; column++) {
				var field = fields[index + column];
				if (!field) {
					continue;
				}
				Array.prototype.forEach.call(selects[column].options, function (option) {
					if (option.value === field.name) {
						option.selected = true;
					}
				});
			}
		}

		updatePreview(builder);
	}

	if (gridBuilder) {
		gridBuilder.querySelectorAll('.ajsb-cf-grid-row-editor').forEach(function (row) {
			renderColumns(row, gridBuilder);
		});
		reindexRows(gridBuilder);

		gridBuilder.addEventListener('change', function (event) {
			var target = event.target;
			var row = target && target.closest ? target.closest('.ajsb-cf-grid-row-editor') : null;
			if (!row) {
				return;
			}
			if (target.classList.contains('ajsb-cf-grid-columns')) {
				renderColumns(row, gridBuilder);
			} else if (target.closest('.ajsb-cf-grid-col-editor')) {
				updatePreview(gridBuilder);
			}
		});

		gridBuilder.addEventListener('click', function (event) {
			var target = event.target;
			if (!target || !target.closest) {
				return;
			}

			var row = target.closest('.ajsb-cf-grid-row-editor');

			if (target.closest('.ajsb-cf-grid-add-row')) {
				addRow(gridBuilder);
				return;
			}

			if (target.closest('.ajsb-cf-grid-auto')) {
				autoFill(gridBuilder);
				return;
			}

			if (target.closest('.ajsb-cf-grid-remove-row') && row) {
				row.remove();
				reindexRows(gridBuilder);
				return;
			}

			if (target.closest('.ajsb-cf-grid-move-up') && row) {
				var previous = row.previousElementSibling;
				if (previous) {
					row.parentNode.insertBefore(row, previous);
					reindexRows(gridBuilder);
				}
				return;
			}

			if (target.closest('.ajsb-cf-grid-move-down') && row) {
				var next = row.nextElementSibling;
				if (next) {
					row.parentNode.insertBefore(next, row);
					reindexRows(gridBuilder);
				}
			}
		});
	}
}());
