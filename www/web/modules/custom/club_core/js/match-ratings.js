/**
 * Známky zápasu: změna nominace hned obnoví tabulku známek (AJAX).
 */
((Drupal, $, once) => {
  let timer;
  const watched = '[data-drupal-selector="edit-field-lineup-wrapper"], [data-drupal-selector="edit-field-substitutes-wrapper"]';
  const refresh = (event) => {
    if (!event.target.closest || !event.target.closest(watched)) {
      return;
    }
    clearTimeout(timer);
    // Krátká prodleva: autocomplete vyvolá change i autocompleteclose zároveň.
    timer = setTimeout(() => $('[data-club-ratings-refresh]').trigger('mousedown'), 300);
  };
  Drupal.behaviors.clubMatchRatings = {
    attach(context) {
      once('club-match-ratings', 'body', context).forEach(() => {
        document.addEventListener('change', refresh);
        $(document).on('autocompleteclose', refresh);
      });
    },
  };
})(Drupal, jQuery, once);
