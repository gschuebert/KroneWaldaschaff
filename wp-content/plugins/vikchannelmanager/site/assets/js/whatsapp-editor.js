(function(w) {
	'use strict';

	/**
	 * WhatsApp editor class.
	 */
	w['VCMWhatsAppEditor'] = class VCMWhatsAppEditor {
		/**
		 * Class constructor.
		 * 
		 * @param  mixed  The DOM textarea element.
		 */
		constructor(textarea) {
			this.textarea = textarea;
			this.commands = {};

			if (this.textarea?.type !== 'textarea') {
				throw new Error('Invalid textarea element');
			}
		}

		/**
		 * Returns the textarea current value.
		 * 
		 * @return  string
		 */
		getValue() {
			return this.textarea.value;
		}

		/**
		 * Sets the textarea current value.
		 * 
		 * @param   string  value
		 * 
		 * @return  void
		 */
		setValue(value) {
			this.textarea.value = value;
			this.textarea.dispatchEvent(new Event('input'));
		}

		/**
		 * Adds the specified text at the end of the current textarea value.
		 * 
		 * @param   string  value
		 * 
		 * @return  void
		 */
		append(value) {
			this.setValue(this.getValue() + value);
		}

		/**
		 * Adds the specified text at the beginning of the current textarea value.
		 * 
		 * @param   string  value
		 * 
		 * @return  void
		 */
		prepend(value) {
			this.setValue(value + this.getValue());
		}

		/**
		 * Returns the text at the specified range.
		 * 
		 * @param   int  start
		 * @param   int  end
		 * 
		 * @return  void
		 */
		getTextAt(start, end) {
			// get selected text
			return this.getValue().substring(start, end);
		}

		/**
		 * Returns the selected text.
		 * 
		 * @return  string
		 */
		getSelectedText() {
			// get selection range
			const range = this.getSelectionRange();

			// get selected text
			return this.getTextAt(range.start, range.end);
		}

		/**
		 * Returns the selected text.
		 * 
		 * @return  string
		 */
		replaceSelectedText(text) {
			// grab focus before invoking command
			this.textarea.focus();

			let res = false;

			if (document.queryCommandSupported('insertText')) {
				// invoke document command for UNDO/REDO support
				res = document.execCommand('insertText', false, text);
			}

			if (!res) {
				// command not supported, replace text
				this.textarea.setRangeText(text);
				this.textarea.dispatchEvent(new Event('input'));
			}
		}

		/**
		 * Returns the selection range.
		 * 
		 * @return  object
		 */
		getSelectionRange() {
			return {
				start: this.textarea.selectionStart,
				end: this.textarea.selectionEnd,
			};
		}

		/**
		 * Sets the selection range.
		 * 
		 * @param   int  start
		 * @param   int  end
		 * 
		 * @return  void
		 */
		setSelectionRange(start, end) {
			this.textarea.focus();
			this.textarea.setSelectionRange(start, end);
		}

		/**
		 * Returns the current caret position.
		 * 
		 * @return  int
		 */
		getCaret() {
			return this.getSelectionRange().start;
		}

		/**
		 * Sets the caret position.
		 * 
		 * @param   int  position
		 * 
		 * @return  void
		 */
		setCaret(position) {
			this.setSelectionRange(position, position);
		}

		/**
		 * Executes the specified command.
		 * 
		 * @param   string  cmd  The command role.
		 * 
		 * @return  void
		 */
		execute(cmd) {
			// merge internal and global commands
			const commands = Object.assign({}, VCMWhatsAppEditor.commands, this.commands);

			if (!commands.hasOwnProperty(cmd)) {
				throw new Error(`Invalid ${cmd} command!`);
			}

			commands[cmd](this);
		}

		/**
		 * Registers a new command for the current instance only.
		 * 
		 * @param   string  cmd   The command role.
		 * @param   mixed   tool  The callable tool.
		 * 
		 * @return  void
		 */
		register(cmd, tool) {
			this.commands[cmd] = tool;
		}

		/**
		 * Converts WhatsApp markup syntax into HTML.
		 * 
		 * @param   string  text  The text to parse.
		 * @param   object  tags  A lookup of supported tags.
		 * 
		 * @return  string  The formatted text (HTML).
		 */
		static preview(text, tags) {
			tags = tags || {};

			let lookup = [];

			// escape "<" character to prevent tags opening detection
			text = text.replace(/</g, '&lt;');

            // exclude tags from formatting
            text = text.replace(/{{([a-zA-Z0-9_\-]+)}}/g, (match, tag) => {
            	// in case we support a valid placeholder, use it immediately
            	if (tags.hasOwnProperty(tag)) {
            		return tags[tag];
            	}

            	// exclude tag from next parsers otherwise
                lookup.push(match);
                return '[[$' + lookup.length + ']]';
            });

            // Code block ```code```
            text = text.replace(/```([\s\S]*?)```/g, (match, code) => {
                return `<pre><code>${code}</code></pre>`;
            });

            // Inline code `code`
            text = text.replace(/`([^`\n]+)`/g, (match, code) => {
                return `<code>${code}</code>`;
            });

            // Bold *text*
            text = text.replace(/\*([^*\n]+)\*/g, (match, bold) => {
                return `<strong>${bold}</strong>`;
            });

            // Italic _text_
            text = text.replace(/_([^_\n]+)_/g, (match, italic) => {
                return `<em>${italic}</em>`;
            });

            // Strikethrough ~text~
            text = text.replace(/~([^~\n]+)~/g, (match, del) => {
                return `<del>${del}</del>`;
            });

            // Blockquote > quote
            text = text.replace(/(^|\n)>\s(.*(?:\n>\s?.*)*)\n?/g, (match) => {
                const content = match.replace(/(^|\n)>\s?/g, "\n").trim();
                return `\n<blockquote>${content}</blockquote>`;
            });

            // Bullet list
            text = text.replace(/(?:\n|^)(?:- (.*?)(?:\n|$))+/g, (match) => {
            	let lis = match.trim().split("\n").filter(li => li).map((li) => {
            		return '<li>' + li.replace(/^- /, '') + '</li>';
            	});

            	return '\n<ul>' + lis.join('') + '</ul>';
            });

            // restore safe blocks
            text = text.replace(/\[\[\$([0-9]+)\]\]/g, (match, index) => {
                return lookup[parseInt(index) - 1];
            });

            // add break lines
            text = text.replace(/\n/g, '<br>');

            return text;
		}
	}

	/**
	 * A lookup of support commands.
	 */
	VCMWhatsAppEditor.commands = {
		/**
		 * Bold markup: *bold*.
		 */
		bold: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			if (!selected.match(/^\*[^\*]*\*$/)) {
				selected = '*' + selected + '*';
				caret--;
			} else {
				selected = selected.replace(/^\*/, '');
				selected = selected.replace(/\*$/, '');
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
		/**
		 * Italic markup: _italic_.
		 */
		italic: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			if (!selected.match(/^\_[^\_]*\_$/)) {
				selected = '_' + selected + '_';
				caret--;
			} else {
				selected = selected.replace(/^\_/, '');
				selected = selected.replace(/\_$/, '');
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
		/**
		 * Strikethrough markup: ~del~.
		 */
		del: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			if (!selected.match(/^\~[^\~]*\~$/)) {
				selected = '~' + selected + '~';
				caret--;
			} else {
				selected = selected.replace(/^\~/, '');
				selected = selected.replace(/\~$/, '');
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
		/**
		 * Bullet list markup:
		 * 
		 * - item #1
		 * - item #2
		 */
		list: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			if (selected.substr(0, 2) != '- ') {
				// prepend first bullet
				selected = '- ' + selected;

				// check for other new lines
				selected = selected.replace(/\n/g, "\n- ");

				// check if we should send the selected text into a new line
				let range = editor.getSelectionRange();
				if (range.start > 0 && editor.getTextAt(range.start - 1, range.end).match(/^[^\n]/)) {
					selected = '\n' + selected;
				}
			} else {
				// remove initial bullet
				selected = selected.substr(2);

				// remove all the other bullets
				selected = selected.replace(/\n- /g, "\n");
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
		/**
		 * Quotation markup:
		 * 
		 * > Quote goes here...
		 */
		quote: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			if (selected.substr(0, 2) != '> ') {
				// prepend first quotation
				selected = '> ' + selected;

				// check for other new lines
				selected = selected.replace(/\n/g, "\n> ");

				// check if we should send the selected text into a new line
				let range = editor.getSelectionRange();
				if (range.start > 0 && editor.getTextAt(range.start - 1, range.end).match(/^[^\n]/)) {
					selected = '\n' + selected;
				}
			} else {
				// remove initial quotation
				selected = selected.substr(2);

				// remove all the other quotations
				selected = selected.replace(/\n> /g, "\n");
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
		/**
		 * Code markup: `inline` or ```Block```
		 */
		code: (editor) => {
			let selected = editor.getSelectedText();
			let caret = editor.getCaret();

			// check if we are handling a multiline code
			if (selected.match(/\n/)) {
				let matches = selected.match(/^```/);

				// check if we should attach or detach the code block
				if (!matches) {
					selected = '```' + selected + '```';
					caret -= 3;

					// check if we should send the selected text into a new line
					let range = editor.getSelectionRange();
					if (range.start > 0 && editor.getTextAt(range.start - 1, range.end).match(/^[^\n]/)) {
						selected = '\n' + selected;
					}
				} else {
					selected = selected.replace(/^```/, '');
					selected = selected.replace(/```$/, '');
				}
			} else {

				// check if we should attach or detach the inline code
				if (selected.substr(0, 1) != '`') {
					selected = '`' + selected + '`';
					caret--;
				} else {
					selected = selected.replace(/^`/, '');
					selected = selected.replace(/`$/, '');
				}
			}

			editor.replaceSelectedText(selected);
			editor.setCaret(caret + selected.length);
		},
	};
})(window);