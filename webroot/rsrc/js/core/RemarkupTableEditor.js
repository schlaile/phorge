/**
 * @requires javelin-install
 *           javelin-dom
 *           javelin-stratcom
 *           javelin-mask
 *           javelin-vector
 *           phabricator-textareautils
 *           phabricator-remarkup-table-editor-css
 * @provides phabricator-remarkup-table-editor
 * @javelin
 */

/**
 * Edit a simple Remarkup table ("| a | b |") in a grid of inputs instead of
 * in the raw text, where wide tables quickly become impossible to follow.
 *
 * The static methods find, parse and format table text without touching the
 * DOM; an instance shows the editor dialog.
 */
JX.install('RemarkupTableEditor', {

  construct: function(area, pht) {
    this._area = area;
    this._pht = pht;
  },

  events: ['close'],

  statics: {

    /**
     * Does the line containing offset "pos" start a table row?
     */
    isTableLine: function(text, pos) {
      var start = text.lastIndexOf('\n', pos - 1) + 1;
      var end = text.indexOf('\n', pos);
      if (end < 0) {
        end = text.length;
      }
      return JX.RemarkupTableEditor._isRowText(text.slice(start, end));
    },

    _isRowText: function(line) {
      // Same test as PhutilRemarkupSimpleTableBlockRule.
      return /^\s*\|/.test(line);
    },

    /**
     * Find the block of table lines around offset "pos". Returns null, or
     * {start, end, lines}; "end" is the end of the last line, before its
     * newline.
     */
    findBlock: function(text, pos) {
      if (!JX.RemarkupTableEditor.isTableLine(text, pos)) {
        return null;
      }

      var lines = text.split('\n');
      var offsets = [];
      var offset = 0;
      var ii;
      for (ii = 0; ii < lines.length; ii++) {
        offsets.push(offset);
        offset += lines[ii].length + 1;
      }

      var current = 0;
      for (ii = 0; ii < lines.length; ii++) {
        if (offsets[ii] <= pos) {
          current = ii;
        }
      }

      var is_row = JX.RemarkupTableEditor._isRowText;
      var first = current;
      while (first > 0 && is_row(lines[first - 1])) {
        first--;
      }
      var last = current;
      while (last < lines.length - 1 && is_row(lines[last + 1])) {
        last++;
      }

      return {
        start: offsets[first],
        end: offsets[last] + lines[last].length,
        lines: lines.slice(first, last + 1)
      };
    },

    /**
     * Split one table line into cells, the way the Remarkup table rule does:
     * a "|" inside a "[[ link | name ]]" does not end a cell.
     */
    parseRow: function(line) {
      line = line.replace(/\|+$/, '');
      var pattern = /\|((?:\[\[.*?\]\]|[^|[]+|\[[^|[])*)/g;
      var cells = [];
      var match;
      while ((match = pattern.exec(line)) !== null) {
        cells.push(match[1].trim());
        if (match[0].length === 0) {
          pattern.lastIndex++;
        }
      }
      return cells;
    },

    /**
     * Parse table lines into {rows: [{cells, header}], columns}. A row of
     * only "---" cells marks the row above it as a header row; it is not a
     * row of its own.
     */
    parse: function(lines) {
      var rows = [];
      for (var ii = 0; ii < lines.length; ii++) {
        var cells = JX.RemarkupTableEditor.parseRow(lines[ii]);

        var any_header = false;
        var any_content = false;
        for (var jj = 0; jj < cells.length; jj++) {
          if (cells[jj].length) {
            if (/^--+$/.test(cells[jj])) {
              any_header = true;
            } else {
              any_content = true;
            }
          }
        }

        if (any_header && !any_content) {
          if (rows.length) {
            rows[rows.length - 1].header = true;
          }
          continue;
        }

        rows.push({cells: cells, header: false});
      }

      if (!rows.length) {
        rows.push({cells: [''], header: false});
      }

      return JX.RemarkupTableEditor._normalize(rows);
    },

    /**
     * Build a table from pasted text: one row per line, cells separated by
     * tabs (as copied from a spreadsheet).
     */
    fromText: function(text) {
      var lines = text.replace(/\n+$/, '').split('\n');
      var rows = [];
      for (var ii = 0; ii < lines.length; ii++) {
        rows.push({cells: lines[ii].split('\t'), header: false});
      }
      return JX.RemarkupTableEditor._normalize(rows);
    },

    newTable: function(columns, rows) {
      var result = [];
      for (var ii = 0; ii < rows; ii++) {
        var cells = [];
        for (var jj = 0; jj < columns; jj++) {
          cells.push('');
        }
        result.push({cells: cells, header: (ii === 0)});
      }
      return JX.RemarkupTableEditor._normalize(result);
    },

    _normalize: function(rows) {
      var columns = 1;
      var ii;
      for (ii = 0; ii < rows.length; ii++) {
        columns = Math.max(columns, rows[ii].cells.length);
      }
      for (ii = 0; ii < rows.length; ii++) {
        while (rows[ii].cells.length < columns) {
          rows[ii].cells.push('');
        }
      }
      return {rows: rows, columns: columns};
    },

    /**
     * Make a cell value safe for a table line: one line, and no "|" outside
     * of links, since that would start a new cell. Returns {text, changed}.
     */
    cleanCell: function(value) {
      var text = String(value).replace(/[\r\n\t]+/g, ' ').trim();
      var parts = text.split(/(\[\[.*?\]\])/);
      var changed = false;
      for (var ii = 0; ii < parts.length; ii += 2) {
        if (parts[ii].indexOf('|') >= 0) {
          changed = true;
          parts[ii] = parts[ii].replace(/\s*\|\s*/g, ' / ');
        }
      }
      return {text: parts.join('').trim(), changed: changed};
    },

    /**
     * Write a table back as text, with the columns padded so that they line
     * up in a monospaced editor.
     */
    format: function(table) {
      var self = JX.RemarkupTableEditor;
      var widths = [];
      var rows = [];
      var ii;
      var jj;

      for (jj = 0; jj < table.columns; jj++) {
        widths.push(3);
      }

      for (ii = 0; ii < table.rows.length; ii++) {
        var cells = [];
        for (jj = 0; jj < table.columns; jj++) {
          var text = self.cleanCell(table.rows[ii].cells[jj] || '').text;
          widths[jj] = Math.max(widths[jj], self._width(text));
          cells.push(text);
        }
        rows.push(cells);
      }

      var lines = [];
      for (ii = 0; ii < rows.length; ii++) {
        var padded = [];
        for (jj = 0; jj < table.columns; jj++) {
          padded.push(self._pad(rows[ii][jj], widths[jj]));
        }
        lines.push('| ' + padded.join(' | ') + ' |');

        if (table.rows[ii].header) {
          var dashes = [];
          for (jj = 0; jj < table.columns; jj++) {
            dashes.push(new Array(widths[jj] + 3).join('-'));
          }
          lines.push('|' + dashes.join('|') + '|');
        }
      }

      return lines.join('\n');
    },

    _width: function(text) {
      // Count characters, not UTF-16 code units.
      return text.replace(/[\uD800-\uDBFF][\uDC00-\uDFFF]/g, '_').length;
    },

    _pad: function(text, width) {
      var missing = width - JX.RemarkupTableEditor._width(text);
      return text + new Array(missing + 1).join(' ');
    }
  },

  members: {
    _area: null,
    _pht: null,
    _table: null,
    _block: null,
    _root: null,
    _grid: null,
    _notice: null,
    _headerBox: null,
    _inputs: null,
    _focus: null,
    _listeners: null,

    /**
     * Open the editor for the table around the cursor, or for a new table
     * at the cursor if there is none there.
     */
    open: function() {
      var self = JX.RemarkupTableEditor;
      var area = this._area;
      var text = area.value;
      var range = JX.TextAreaUtils.getSelectionRange(area);

      var block = self.findBlock(text, range.start);
      if (block) {
        this._block = block;
        this._table = self.parse(block.lines);
        this._focus = this._cellAt(block, range.start);
      } else {
        this._block = {start: range.start, end: range.end, lines: null};
        var selected = text.slice(range.start, range.end);
        if (selected.length) {
          this._table = self.fromText(selected);
        } else {
          this._table = self.newTable(3, 3);
        }
        this._focus = {row: 0, column: 0};
      }

      this._render();
    },

    _cellAt: function(block, pos) {
      // Map the cursor to the cell it is in, to focus that cell.
      var offset = block.start;
      var row = 0;
      for (var ii = 0; ii < block.lines.length; ii++) {
        var line = block.lines[ii];
        var cells = JX.RemarkupTableEditor.parseRow(line);
        var is_marker = cells.length && cells.every(function(c) {
          return !c.length || /^--+$/.test(c);
        });
        if (pos <= offset + line.length) {
          if (is_marker) {
            return {row: Math.max(0, row - 1), column: 0};
          }
          var before = line.slice(0, pos - offset);
          var column = JX.RemarkupTableEditor.parseRow(before).length - 1;
          return {
            row: row,
            column: Math.max(0, Math.min(column, this._table.columns - 1))
          };
        }
        offset += line.length + 1;
        if (!is_marker) {
          row++;
        }
      }
      return {row: 0, column: 0};
    },

    _render: function() {
      var pht = this._pht;
      var is_new = !this._block.lines;

      var title = is_new ? pht('Insert Table') : pht('Edit Table');

      var header = JX.$N(
        'div',
        {className: 'aphront-dialog-head'},
        JX.$N(
          'div',
          {className: 'phui-header-shell'},
          JX.$N(
            'h1',
            {className: 'phui-header-view'},
            JX.$N(
              'div',
              {className: 'phui-header-row'},
              JX.$N(
                'div',
                {className: 'phui-header-col2'},
                JX.$N('span', {className: 'phui-header-header'}, title))))));

      this._headerBox = JX.$N('input', {type: 'checkbox'});
      this._headerBox.checked = !!this._table.rows[0].header;

      var toolbar = JX.$N(
        'div',
        {className: 'remarkup-table-editor-toolbar'},
        [
          JX.$N('span', {className: 'remarkup-table-editor-group'},
            pht('Row:')),
          this._button('row-above', 'fa-plus', pht('Above'),
            pht('Insert Row Above')),
          this._button('row-below', 'fa-plus', pht('Below'),
            pht('Insert Row Below')),
          this._button('row-up', 'fa-arrow-up', null, pht('Move Row Up')),
          this._button('row-down', 'fa-arrow-down', null,
            pht('Move Row Down')),
          this._button('row-delete', 'fa-trash-o', null, pht('Delete Row')),
          JX.$N('span', {className: 'remarkup-table-editor-separator'}),
          JX.$N('span', {className: 'remarkup-table-editor-group'},
            pht('Column:')),
          this._button('column-left', 'fa-plus', pht('Left'),
            pht('Insert Column Left')),
          this._button('column-right', 'fa-plus', pht('Right'),
            pht('Insert Column Right')),
          this._button('column-move-left', 'fa-arrow-left', null,
            pht('Move Column Left')),
          this._button('column-move-right', 'fa-arrow-right', null,
            pht('Move Column Right')),
          this._button('column-delete', 'fa-trash-o', null,
            pht('Delete Column')),
          JX.$N('span', {className: 'remarkup-table-editor-separator'}),
          JX.$N(
            'label',
            {className: 'remarkup-table-editor-header-toggle'},
            [this._headerBox, ' ', pht('First Row Is Header')])
        ]);

      this._grid = JX.$N('div', {className: 'remarkup-table-editor-grid'});

      this._notice = JX.$N(
        'div',
        {className: 'remarkup-table-editor-notice'},
        pht('A "|" in a cell would start a new cell; it becomes "/".'));

      var hint = JX.$N(
        'div',
        {className: 'remarkup-table-editor-hint'},
        pht(
          'Tab: next cell. Enter: cell below. ' +
          'Ctrl+Enter: apply. Escape: cancel.'));

      var body = JX.$N(
        'div',
        {className: 'aphront-dialog-body grouped'},
        [toolbar, this._grid, this._notice, hint]);

      var apply = JX.$N(
        'button',
        {type: 'button', sigil: 'remarkup-table-editor-apply'},
        is_new ? pht('Insert Table') : pht('Apply'));

      var cancel = JX.$N(
        'button',
        {
          type: 'button',
          className: 'button-grey',
          sigil: 'remarkup-table-editor-cancel'
        },
        pht('Cancel'));

      var tail = JX.$N(
        'div',
        {className: 'aphront-dialog-tail grouped'},
        [apply, cancel]);

      var dialog = JX.$N(
        'div',
        {
          className: 'aphront-dialog-view aphront-dialog-view-width-full',
          role: 'dialog'
        },
        [header, body, tail]);

      this._root = JX.$N(
        'div',
        {className: 'jx-client-dialog remarkup-table-editor-dialog'},
        dialog);

      this._renderGrid();
      this._listen();

      JX.Mask.show();
      document.body.appendChild(this._root);

      var v = JX.Vector.getViewport();
      var s = JX.Vector.getScroll();
      var d = JX.Vector.getDim(this._root);
      var offset = Math.min(Math.max(20, (v.y - d.y) / 2), 100);
      JX.$V(0, s.y + offset).setPos(this._root);

      this._focusCell(this._focus.row, this._focus.column);
      window.scrollTo(s.x, s.y);
    },

    _button: function(action, icon, label, title) {
      var content = [
        JX.$N('span', {className: 'phui-icon-view phui-font-fa ' + icon})
      ];
      if (label) {
        content.push(
          JX.$N('span', {className: 'remarkup-table-editor-label'}, label));
      }
      return JX.$N(
        'button',
        {
          type: 'button',
          className: 'button-grey remarkup-table-editor-button',
          title: title,
          'aria-label': title,
          sigil: 'remarkup-table-editor-action',
          meta: {action: action}
        },
        content);
    },

    _renderGrid: function() {
      var table = this._table;
      var rows = [];
      this._inputs = [];

      var is_header = this._headerBox.checked;

      for (var ii = 0; ii < table.rows.length; ii++) {
        var cells = [];
        var inputs = [];
        for (var jj = 0; jj < table.columns; jj++) {
          var input = JX.$N(
            'input',
            {
              type: 'text',
              className: 'remarkup-table-editor-cell',
              sigil: 'remarkup-table-editor-cell',
              meta: {row: ii, column: jj}
            });
          input.value = table.rows[ii].cells[jj];
          inputs.push(input);
          cells.push(JX.$N('td', {}, input));
        }
        this._inputs.push(inputs);

        var row_class = null;
        if (ii === 0 ? is_header : table.rows[ii].header) {
          row_class = 'remarkup-table-editor-header';
        }
        rows.push(JX.$N('tr', {className: row_class}, cells));
      }

      JX.DOM.setContent(
        this._grid,
        JX.$N('table', {className: 'remarkup-table-editor-table'}, rows));

      this._resizeColumns();
      this._updateNotice();
    },

    _resizeColumns: function() {
      // Size each column to its longest value, within limits, so the grid
      // looks like the table will.
      var table = this._table;
      for (var jj = 0; jj < table.columns; jj++) {
        var size = 6;
        for (var ii = 0; ii < this._inputs.length; ii++) {
          var len = JX.RemarkupTableEditor._width(this._inputs[ii][jj].value);
          size = Math.max(size, len + 2);
        }
        size = Math.min(size, 40);
        for (ii = 0; ii < this._inputs.length; ii++) {
          this._inputs[ii][jj].parentNode.style.minWidth = size + 'ch';
        }
      }
    },

    _updateNotice: function() {
      var changed = false;
      for (var ii = 0; ii < this._inputs.length && !changed; ii++) {
        for (var jj = 0; jj < this._inputs[ii].length; jj++) {
          var value = this._inputs[ii][jj].value;
          if (JX.RemarkupTableEditor.cleanCell(value).changed) {
            changed = true;
            break;
          }
        }
      }
      JX.DOM.alterClass(
        this._notice,
        'remarkup-table-editor-notice-visible',
        changed);
    },

    _sync: function() {
      // Read the inputs back into the table.
      for (var ii = 0; ii < this._inputs.length; ii++) {
        for (var jj = 0; jj < this._inputs[ii].length; jj++) {
          this._table.rows[ii].cells[jj] = this._inputs[ii][jj].value;
        }
      }
      this._table.rows[0].header = this._headerBox.checked;
    },

    _focusCell: function(row, column) {
      var rows = this._inputs.length;
      var columns = this._table.columns;
      row = Math.max(0, Math.min(row, rows - 1));
      column = Math.max(0, Math.min(column, columns - 1));
      this._focus = {row: row, column: column};
      var input = this._inputs[row][column];
      input.focus();
      input.select();
    },

    _newRow: function() {
      var cells = [];
      for (var jj = 0; jj < this._table.columns; jj++) {
        cells.push('');
      }
      return {cells: cells, header: false};
    },

    _act: function(action) {
      this._sync();

      var table = this._table;
      var rows = table.rows;
      var r = this._focus.row;
      var c = this._focus.column;
      var ii;
      var tmp;

      switch (action) {
        case 'row-above':
          rows.splice(r, 0, this._newRow());
          if (r === 0 && rows[1].header) {
            // Keep the header on top: the new row is the header now.
            rows[0].header = true;
            rows[1].header = false;
          }
          break;
        case 'row-below':
          rows.splice(r + 1, 0, this._newRow());
          r++;
          break;
        case 'row-up':
          if (r > 0) {
            tmp = rows[r - 1].cells;
            rows[r - 1].cells = rows[r].cells;
            rows[r].cells = tmp;
            r--;
          }
          break;
        case 'row-down':
          if (r < rows.length - 1) {
            tmp = rows[r + 1].cells;
            rows[r + 1].cells = rows[r].cells;
            rows[r].cells = tmp;
            r++;
          }
          break;
        case 'row-delete':
          if (rows.length > 1) {
            var header = rows[r].header;
            rows.splice(r, 1);
            if (r === 0 && header) {
              rows[0].header = true;
            }
          }
          break;
        case 'column-left':
        case 'column-right':
          var at = (action == 'column-left') ? c : c + 1;
          for (ii = 0; ii < rows.length; ii++) {
            rows[ii].cells.splice(at, 0, '');
          }
          table.columns++;
          c = at;
          break;
        case 'column-move-left':
        case 'column-move-right':
          var to = (action == 'column-move-left') ? c - 1 : c + 1;
          if (to >= 0 && to < table.columns) {
            for (ii = 0; ii < rows.length; ii++) {
              tmp = rows[ii].cells[to];
              rows[ii].cells[to] = rows[ii].cells[c];
              rows[ii].cells[c] = tmp;
            }
            c = to;
          }
          break;
        case 'column-delete':
          if (table.columns > 1) {
            for (ii = 0; ii < rows.length; ii++) {
              rows[ii].cells.splice(c, 1);
            }
            table.columns--;
          }
          break;
      }

      this._headerBox.checked = !!rows[0].header;
      this._renderGrid();
      this._focusCell(r, c);
    },

    _listen: function() {
      var root = this._root;
      var listeners = [];

      listeners.push(JX.DOM.listen(
        root,
        'click',
        'remarkup-table-editor-action',
        JX.bind(this, function(e) {
          e.kill();
          this._act(e.getNodeData('remarkup-table-editor-action').action);
        })));

      listeners.push(JX.DOM.listen(
        root,
        'click',
        'remarkup-table-editor-apply',
        JX.bind(this, function(e) {
          e.kill();
          this._apply();
        })));

      listeners.push(JX.DOM.listen(
        root,
        'click',
        'remarkup-table-editor-cancel',
        JX.bind(this, function(e) {
          e.kill();
          this._close();
        })));

      listeners.push(JX.DOM.listen(
        this._headerBox,
        'click',
        null,
        JX.bind(this, function() {
          this._sync();
          this._renderGrid();
          this._focusCell(0, this._focus.column);
        })));

      listeners.push(JX.DOM.listen(
        root,
        'focus',
        'remarkup-table-editor-cell',
        JX.bind(this, function(e) {
          var data = e.getNodeData('remarkup-table-editor-cell');
          this._focus = {row: data.row, column: data.column};
        })));

      listeners.push(JX.DOM.listen(
        root,
        'keyup',
        'remarkup-table-editor-cell',
        JX.bind(this, function() {
          this._updateNotice();
        })));

      listeners.push(JX.DOM.listen(
        root,
        'keydown',
        null,
        JX.bind(this, this._onkeydown)));

      this._listeners = listeners;
    },

    _onkeydown: function(e) {
      var key = e.getSpecialKey();
      var raw = e.getRawEvent();

      if (key == 'esc') {
        // Don't let the editor leave fullscreen mode, too.
        e.kill();
        this._close();
        return;
      }

      if (key == 'return' && (raw.ctrlKey || raw.metaKey)) {
        e.kill();
        this._apply();
        return;
      }

      if (!e.getNode('remarkup-table-editor-cell')) {
        return;
      }

      var data = e.getNodeData('remarkup-table-editor-cell');
      var last_row = this._inputs.length - 1;
      var last_column = this._table.columns - 1;

      if (key == 'return') {
        e.kill();
        if (data.row == last_row) {
          this._act('row-below');
        } else {
          this._focusCell(data.row + 1, data.column);
        }
        return;
      }

      if (key == 'tab' && !raw.shiftKey) {
        if (data.row == last_row && data.column == last_column) {
          e.kill();
          this._focus = {row: data.row, column: 0};
          this._act('row-below');
        }
      }
    },

    _apply: function() {
      this._sync();

      var area = this._area;
      var text = JX.RemarkupTableEditor.format(this._table);
      var start = this._block.start;
      var end = this._block.end;

      if (!this._block.lines) {
        // A new table must stand in its own block.
        var before = area.value.slice(0, start);
        var after = area.value.slice(end);
        if (before.length && !/\n\n$/.test(before)) {
          text = (/\n$/.test(before) ? '\n' : '\n\n') + text;
        }
        if (!after.length) {
          text = text + '\n';
        } else if (!/^\n\n/.test(after)) {
          text = text + (/^\n/.test(after) ? '\n' : '\n\n');
        }
      }

      this._close();
      this._replace(area, start, end, text);
    },

    _replace: function(area, start, end, text) {
      JX.DOM.focus(area);
      area.setSelectionRange(start, end);

      // Insert as typing, so the browser's undo can take the change back.
      var done = false;
      try {
        done = document.execCommand('insertText', false, text);
      } catch (ex) {
        done = false;
      }
      if (!done || area.value.slice(start, start + text.length) !== text) {
        area.value = area.value.slice(0, start) + text + area.value.slice(end);
      }

      var caret = start + text.replace(/\n+$/, '').length;
      area.setSelectionRange(caret, caret);
    },

    _close: function() {
      if (!this._root) {
        return;
      }
      for (var ii = 0; ii < this._listeners.length; ii++) {
        this._listeners[ii].remove();
      }
      JX.DOM.remove(this._root);
      this._root = null;
      JX.Mask.hide();
      JX.DOM.focus(this._area);
      this.invoke('close');
    }
  }

});
