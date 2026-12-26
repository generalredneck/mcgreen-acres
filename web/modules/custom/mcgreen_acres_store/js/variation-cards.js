/**
 * @file
 * Scrolling behavior for the product variation cards.
 */

((Drupal, once) => {
  // Scroll positions by product, to survive the AJAX replacement of the form.
  const positions = {};
  // Products whose focused card is being replaced. Core cannot refocus it, as
  // the rebuilt radios get new data-drupal-selector values.
  const refocus = new Set();

  Drupal.behaviors.mcgreenVariationCards = {
    attach(context) {
      once('variation-cards', '[data-variation-cards]', context).forEach(
        (wrapper) => {
          const scroller = wrapper.querySelector('.form-radios');
          const key = wrapper.dataset.variationCards;

          const arrows = [
            ['left', -1, '‹', Drupal.t('Scroll to previous options')],
            ['right', 1, '›', Drupal.t('Scroll to more options')],
          ].map(([side, direction, symbol, label]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `variation-cards__arrow variation-cards__arrow--${side}`;
            button.setAttribute('aria-label', label);
            button.textContent = symbol;
            button.addEventListener('click', () => {
              scroller.scrollBy({
                left: direction * scroller.clientWidth * 0.8,
                behavior: 'smooth',
              });
            });
            return button;
          });
          wrapper.append(...arrows);

          const update = () => {
            const max = scroller.scrollWidth - scroller.clientWidth;
            wrapper.classList.toggle('can-scroll-left', scroller.scrollLeft > 1);
            wrapper.classList.toggle(
              'can-scroll-right',
              scroller.scrollLeft < max - 1,
            );
          };

          // Bring the selected card into view, moving only the row: the page
          // must not jump.
          const reveal = () => {
            const checked = scroller.querySelector('input:checked');
            if (!checked) {
              return;
            }
            const card = checked.parentElement.getBoundingClientRect();
            const view = scroller.getBoundingClientRect();
            if (card.left < view.left || card.right > view.right) {
              scroller.scrollLeft +=
                card.left - view.left - (view.width - card.width) / 2;
            }
          };

          scroller.scrollLeft = positions[key] || 0;
          reveal();
          update();

          // Lets keyboard users carry on arrowing through the options.
          if (refocus.delete(key)) {
            scroller
              .querySelector('input:checked')
              ?.focus({ preventScroll: true });
          }
          // Capture phase: core's AJAX handler disables the radio, dropping its
          // focus, so this has to be noted first. Arrow keys also fire click.
          scroller.addEventListener(
            'click',
            (event) => {
              if (event.target.matches('input')) {
                refocus.add(key);
              }
            },
            true,
          );

          scroller.addEventListener(
            'scroll',
            () => {
              positions[key] = scroller.scrollLeft;
              update();
            },
            { passive: true },
          );
          new ResizeObserver(update).observe(scroller);
        },
      );
    },
  };
})(Drupal, once);
