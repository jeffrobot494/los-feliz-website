(function (wp) {
  'use strict';
  var el = wp.element.createElement;
  wp.blocks.registerBlockType('lfar/events-upcoming', {
    edit: function () {
      return el('div', wp.blockEditor.useBlockProps(), el('strong', {}, 'Upcoming events'), el('p', {}, 'Imported events appear here automatically, with the next event first.'));
    }, save: function () { return null; }
  });
  wp.blocks.registerBlockType('lfar/events-archive', {
    edit: function (props) {
      var fields = [['label', 'Search label'], ['placeholder', 'Search placeholder'], ['help', 'Search help wording']];
      return el('div', wp.blockEditor.useBlockProps(), el('strong', {}, 'Past events archive'),
        el('p', {}, 'Past events appear automatically, with search and 20 results per page.'),
        fields.map(function (field) {
          return el(wp.components.TextControl, { key: field[0], label: field[1], value: props.attributes[field[0]], onChange: function (value) {
            var update = {}; update[field[0]] = value; props.setAttributes(update);
          }});
        }));
    }, save: function () { return null; }
  });
})(window.wp);
