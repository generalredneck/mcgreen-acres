/**
 * @file
 * auto_submit.js
 *
 * Provides a "form auto-submit" feature for the Better Exposed Filters module.
 */

(function (Drupal, once) {

  /**
   * To make a form auto submit, all you have to do is 3 things:.
   *
   * Use the "better_exposed_filters/auto_submit" js library.
   *
   * On gadgets, you want to auto-submit when changed, add the
   * data-bef-auto-submit attribute. With FAPI, add:
   * @code
   *  '#attributes' => array('data-bef-auto-submit' => ''),
   * @endcode
   *
   * If you want to have auto-submit for every form element, add the
   * data-bef-auto-submit-full-form to the form. With FAPI, add:
   * @code
   *   '#attributes' => array('data-bef-auto-submit-full-form' => ''),
   * @endcode
   *
   * If you want to exclude a field from the bef-auto-submit-full-form auto
   * submission, add an attribute of data-bef-auto-submit-exclude to the form
   * element. With FAPI, add:
   * @code
   *   '#attributes' => array('data-bef-auto-submit-exclude' => ''),
   * @endcode
   *
   * Finally, you have to identify which button you want clicked for autosubmit.
   * The behavior of this button will be honored if it's ajax or not:
   * @code
   *  '#attributes' => array('data-bef-auto-submit-click' => ''),
   * @endcode
   *
   * Currently only 'select', 'radio', 'checkbox' and 'textfield' types are
   * supported. We probably could use additional support for HTML5 input types.
   */
  Drupal.behaviors.betterExposedFiltersAutoSubmit = {
    attach: function (context, settings) {

      let selectors = '';
      if (drupalSettings.better_exposed_filters && drupalSettings.better_exposed_filters.auto_submit_sort_only) {
        selectors = 'form[data-bef-auto-submit-sort-only] .form-item-sort-order';
      }
      else {
        // When exposed as a block, the form #attributes are moved from the form
        // to the block element, thus the second selector.
        // @see \Drupal\block\BlockViewBuilder::preRender
        selectors = 'form[data-bef-auto-submit-full-form], [data-bef-auto-submit-full-form] form, [data-bef-auto-submit]';
      }

      context.querySelectorAll(selectors).forEach(function (container) {
        container.querySelectorAll('input[type="text"]:not(.hasDatepicker), textarea, select, input[type="radio"], input[type="checkbox"]').forEach(setFocus);
      });

      function setFocus(el) {
        // Block-rendered exposed forms live in a separate DOM region from
        // the view they filter.
        if (el.closest('form[data-bef-exposed-block]')) {
          return;
        }
        if (el === document.activeElement) {
          return;
        }

        const observer = new IntersectionObserver((entries) => {

          entries.forEach(entry => {
            if (entry.isIntersecting) {
              // Get the stored selector and cursor position from settings.
              const lastTriggeredSelector = settings.bef_autosubmit_triggered_selector;
              const lastCursorPosition = settings.bef_autosubmit_cursor_position;
              const currentSelector = el.getAttribute('data-drupal-selector');

              if (lastTriggeredSelector && currentSelector) {
                // Extract the base selector without the hash suffix
                const lastTriggeredBase = lastTriggeredSelector.replace(/-[a-z0-9]{11}$/, '');
                const currentBase = currentSelector.replace(/-[a-z0-9]{11}$/, '');

                // Match if the base selectors are the same, or if current element is within
                // the same fieldset as the triggered element
                if (currentBase === lastTriggeredBase ||
                  currentSelector.startsWith(lastTriggeredBase + '-')) {
                  el.focus();
                  // Restore cursor position for text inputs.
                  if (el.matches('input[type="text"], textarea') && typeof lastCursorPosition === 'number') {
                    try {
                      el.setSelectionRange(lastCursorPosition, lastCursorPosition);
                    }
                    catch (e) {
                      // Some input types don't support setSelectionRange.
                    }
                  }
                }
              }
              // Disconnect observer after processing.
              observer.disconnect();
            }
          });
        });

        observer.observe(el);
      }

      // The change event bubbles, so we only need to bind it to the outer form
      // in case of a full form, or a single element when specified explicitly.
      context.querySelectorAll(selectors).forEach(function (el) {
        // Store the current form.
        let needsAutoSubmit = el;

        // Retrieve the autosubmit delay for this particular form.
        let autoSubmitDelay = 500;
        if (el.hasAttribute('data-bef-auto-submit-delay')) {
          autoSubmitDelay = parseInt(el.dataset.befAutoSubmitDelay);
        }
        else if (!el.hasAttribute('data-bef-auto-submit-full-form')) {
          // Find the container but skip checking if this element already is
          // 'form[data-bef-auto-submit-full-form]'.
          const container = el.closest('[data-bef-auto-submit-full-form]');
          if (container && container.hasAttribute('data-bef-auto-submit-delay')) {
            needsAutoSubmit = container;
            autoSubmitDelay = parseInt(container.dataset.befAutoSubmitDelay);
          }
        }

        // Ensure that have a delay.
        autoSubmitDelay = autoSubmitDelay || 500;

        // Attach event listeners.
        once('bef-auto-submit', needsAutoSubmit).forEach(function (el) {
          // Separate debounce instance for date inputs change event.
          const dateInputChangeDebounce = Drupal.debounce(triggerSubmit, autoSubmitDelay, false);
          // On change, trigger the submit immediately unless it's a date
          // input which emits change event as soon as the date value is
          // valid, even if user is still typing.
          el.addEventListener('change', function (ev) {
            return ev.target.type === 'date'
              ? dateInputChangeDebounce(ev)
              : triggerSubmit(ev);
          });
          // On keyup, wait for a specified number of milliseconds before
          // triggering autosubmit. Each new keyup event resets the timer.
          el.addEventListener('keyup', Drupal.debounce(triggerSubmit, autoSubmitDelay, false));
        });
      });

      /**
       * Triggers form autosubmit when conditions are right.
       *
       * - Checks first that the element that was the target of the triggering
       *   event is `:text` or `textarea`, but is not `.hasDatePicker`.
       * - Checks that the keycode of the keyup was not in the list of ignored
       *   keys (navigation keys etc.).
       *
       * @param {object} e - The triggering event.
       */
      function triggerSubmit(e) {
        // e.keyCode: key.
        const ignoredKeyCodes = [
          16, // Shift.
          17, // Ctrl.
          18, // Alt.
          20, // Caps lock.
          33, // Page up.
          34, // Page down.
          35, // End.
          36, // Home.
          37, // Left arrow.
          38, // Up arrow.
          39, // Right arrow.
          40, // Down arrow.
          9, // Tab.
          13, // Enter.
          27,  // Esc.
          32, // Space.
        ];

        // Triggering element.
        const target = e.target;
        const form = target.form || target.closest('form');
        const submit = form.querySelector('[data-bef-auto-submit-click]');
        const mediaQuery = form.dataset.befAutoSubmitMediaQuery;

        // Don't submit when the document doesn't match the media query string.
        if (mediaQuery && !matchMedia(mediaQuery).matches) {
          return true;
        }

        // Don't submit on changes to excluded elements, submit elements, or select2 autocomplete.
        if (target.matches('[data-bef-auto-submit-exclude], input[type="submit"], button[type="submit"], button:not([type]), .select2-search__field, .chosen-search-input')) {
          return true;
        }

        // Submit only if this is a non-datepicker textfield and if the
        // incoming keycode is not one of the excluded values, and it has a
        // minimum character length.
        const textfieldMinimumLength = parseInt(form.dataset.befAutoSubmitMinimumLength || 1);
        const inputTextLength = target.value.length;
        const textfieldHasMinimumLength = (target.matches('input[type="text"]:not(.hasDatepicker), textarea') && inputTextLength >= textfieldMinimumLength) || target.matches('[type="checkbox"], [type="radio"]');
        if (
          (textfieldHasMinimumLength || inputTextLength === 0)
          && !ignoredKeyCodes.includes(e.keyCode)
          && !e.altKey
          && !e.ctrlKey
          && !e.shiftKey
        ) {
          submit.click();
        }
        // Only trigger submit if a change was the trigger (no keyup).
        else if (e.type === 'change') {
          const isTextField = target.matches('input[type="text"]:not(.hasDatepicker), textarea');
          if (isTextField && textfieldHasMinimumLength) {
            submit.click();
          }
          else if (!isTextField) {
            submit.click();
          }
        }

        // Store the selector string (not the element) so it persists after AJAX refresh.
        settings.bef_autosubmit_triggered_selector = target.getAttribute('data-drupal-selector');
        // Store cursor position for text inputs to restore after AJAX.
        if (target.matches('input[type="text"], textarea')) {
          try {
            settings.bef_autosubmit_cursor_position = target.selectionStart;
          }
          catch (err) {
            settings.bef_autosubmit_cursor_position = target.value.length;
          }
        }
      }
    },
  };

}(Drupal, once));
