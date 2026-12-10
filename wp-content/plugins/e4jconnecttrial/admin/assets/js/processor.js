(function($, w) {
	'use strict';

	/**
	 * E4jConnect Trial Processor util class.
	 * 
	 * @since 1.0
	 */
	w['E4JConnectTrialProcessor'] = class E4JConnectTrialProcessor {

		/**
		 * Processes the given step.
		 * 
		 * @param   string  step  The ID of the step to process.
		 * @param   object  args  The arguments to send as request.
		 * 
		 * @return  Promise
		 */
		static process(step, args) {
			// display loading animation
			const loadingBox = $('#activation-step-' + step).find('.step-grid-loading');
			loadingBox.show();

			// create promise for being used by the caller
			return new Promise((resolve, reject) => {
				VBOCore.doAjax(
					// connect with the base URL
					E4JConnectTrialProcessor.baseUrl,
					{
						// define task to process the step
						task: 'activation.process',
						// process the given step
						step: step,
						// and use the provided arguments as request
						args: args,
					},
					(response) => {
						// process (maybe) completed
						resolve(response);
						
						if (typeof response === 'string' && response.length && E4JConnectTrialProcessor.stepsContainer) {
							// replace steps chain
							$(E4JConnectTrialProcessor.stepsContainer).html(response);
						}

						// We don't need to hide the loading process in case of success because
						// the whole chain will be automatically reloaded. In case we have no
						// response instead, I believe that the animation shouldn't be hidden.
					},
					(error) => {
						// hide loading process on error
						loadingBox.hide();

						// process failed
						reject(error);
					}
				);
			});
		}

		/**
		 * Restores the activation process to the given step.
		 * 
		 * @param   string  step    The ID of the step to restore.
		 * @param   string  caller  The ID of the step that requested to restore the process.
		 * 
		 * @return  Promise
		 */
		static restore(step, caller) {
			let loadingBox;

			if (caller) {
				// display loading animation (of the caller)
				loadingBox = $('#activation-step-' + caller).find('.step-grid-loading');
				loadingBox.show();
			}

			// create promise for being used by the caller
			return new Promise((resolve, reject) => {
				VBOCore.doAjax(
					// connect with the base URL
					E4JConnectTrialProcessor.baseUrl,
					{
						// define task to restore the activation process
						task: 'activation.restore',
						// restore to the given step
						step: step,
					},
					(response) => {
						resolve();
						
						if (E4JConnectTrialProcessor.stepsContainer) {
							// replace steps chain
							$(E4JConnectTrialProcessor.stepsContainer).html(response);
						}

						// We don't need to hide the loading process in case of success because
						// the whole chain will be automatically reloaded. In case we have no
						// response instead, I believe that the animation shouldn't be hidden.
					},
					(error) => {
						if (caller) {
							// hide loading process on error
							loadingBox.hide();
						}
						
						// restore failed
						reject(error);
					}
				);
			});
		}

	}

	/**
	 * The base URL used for AJAX request.
	 * 
	 * @var string
	 */
	E4JConnectTrialProcessor.baseUrl = '';

	/**
	 * The DOM element wrapping the steps chain.
	 * The HTML of this element will be replaced by the response received
	 * after completing a process.
	 * 
	 * @var mixed
	 */
	E4JConnectTrialProcessor.stepsContainer = null;

	/**
	 * Determines whether the user is allowed to restore the TRIAL activation
	 * process to a previous step.
	 * 
	 * @var bool
	 */
	E4JConnectTrialProcessor.canUndo = false;

	/**
	 * An array containing all the shortcuts supported by the E4jConnect Trial plugin.
	 * Each element of the array must be an object defining the shortcut and the action
	 * properties, which are respectively used to detect the pressed keys and the
	 * event to dispatch.
	 * 
	 * @var object[]
	 */
	E4JConnectTrialProcessor.shortcuts = [
		/**
		 * Toggle the canUndo property.
		 * Shortcut: CMD+CTRL+Z on Mac, ALT+CTRL+Z otherwise.
		 */
		{
			shortcut: (() => {
				if (navigator.platform.toUpperCase().indexOf('MAC') === 0) {
					// shortcut for mac
					return ['meta', 'ctrl', 'z'];
				}

				return ['alt', 'ctrl', 'z'];
			})(),
			action: () => {
				E4JConnectTrialProcessor.canUndo = !E4JConnectTrialProcessor.canUndo;
			},
		},
	];

	$(function() {
		// register click event on the image of each step to support the restore feature
		$(document).on('click', '.e4jct-process-chain-step-wrapper .step-grid-icon', function() {
			// make sure the restore process is supported
			if (!E4JConnectTrialProcessor.canUndo) {
				return false;
			}

			// fetch the current step
			const current = $('.e4jct-process-chain-step.active').closest('.e4jct-process-chain-step-wrapper');

			// fetch the clicked step
			const target = $(this).closest('.e4jct-process-chain-step-wrapper');

			// make sure the target is not after the current step
			if (current.length && target.index() > current.index()) {
				// cannot restore a future task
				return false;
			}

			// restore activation process to the requested step
			E4JConnectTrialProcessor.restore(target.attr('data-id'), current.attr('data-id'));
		});

		// observe the key pressed to trigger attached events
		$(window).on('keydown', (event) => {
			// go ahead only in case the focus is not held by a text field
			if ($(document.activeElement).is('input,textarea') == true) {
				// prevent shortcuts from catching typed characters
				return true;
			}

			// iterate all the registered shortcuts
			E4JConnectTrialProcessor.shortcuts.forEach((cmd) => {
				// check whether the shortcut is vefified
				if (event.originalEvent.shortcut(cmd.shortcut)) {
					// dispatch the action
					cmd.action();
				}
			});
		});

		// add support to custom FontAwesome icons
		window.FontAwesome.library.add({
            prefix: 'fa-e4j',
            iconName: 'booking',
            icon: [
                70, 70, [], 'e001',
                'M23.075 53.232H12.328V40.377c0-2.74 1.054-4.215 3.414-4.51h7.376a8.01 8.01 0 0 1 8.64 8.661c0 5.479-3.309 8.745-8.64 8.745zm-10.768-34.75V15.11c0-2.95 1.264-4.383 4.004-4.552h5.521c4.72 0 7.586 2.824 7.586 7.586 0 3.582-1.939 7.797-7.376 7.797h-9.694zm24.53 12.855l-1.939-1.096 1.686-1.475c1.981-1.686 5.268-5.521 5.268-12.117C41.852 6.533 34.013 0 21.895 0H6.512C2.903.124.032 3.069 0 6.68V64h22.169c13.487 0 22.169-7.334 22.169-18.713 0-6.111-2.803-11.38-7.544-14.014 M47.837 56.308c0-4.278 3.435-7.734 7.692-7.734a7.74 7.74 0 0 1 7.734 7.734c0 4.278-3.456 7.734-7.734 7.734s-7.692-3.456-7.692-7.734',
            ],
        });
	});

	/**
	 * Checks if the KeyBoard event matches the given shortcut.
	 *
	 * @param   array  keys  The shortcut representation.
	 *
	 * @return  bool   True if matches, otherwise false.
	 */
	KeyboardEvent.prototype.shortcut = function(keys) {
		// get modifiers list
		const modifiers = keys.slice(0);
		// pop character from modifiers
		const keyCode = modifiers.pop();

		// make sure the modifiers are lower case
		modifiers = modifiers.map(mod => mod.toLowerCase());

		let ok = false;

		// validate key code
		if (this.key.toUpperCase() == keyCode.toUpperCase()) {
			// validate modifiers
			ok = true;
			const lookup = ['meta', 'shift', 'alt', 'ctrl'];

			for (let i = 0; i < lookup.length && ok; i++) {
				// check if modifiers is pressed
				let mod = this[lookup[i] + 'Key'];

				if (mod) {
					// if pressed, the shortcut must specify it
					ok &= modifiers.indexOf(lookup[i]) !== -1;
				} else {
					// if not pressed, the shortcut must not include it
					ok &= modifiers.indexOf(lookup[i]) === -1;
				}
			}
		}

		return ok;
	}
})(jQuery, window);