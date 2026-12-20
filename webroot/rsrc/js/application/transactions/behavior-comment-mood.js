/**
 * @requires javelin-behavior
 *           javelin-dom
 *           javelin-stratcom
 * @provides javelin-behavior-comment-mood
 */

/**
 * The mood picker of a comment form: the picture beside the form (or a
 * button on small screens) opens a choice of the author's mood pictures.
 * Without a choice ("Automatic", empty value) the comment actions may
 * preselect a mood, like the status a task is closed with; the server then
 * picks the same one by itself. A choice wins, "none" is the profile picture.
 */
JX.behavior('comment-mood', function(config) {
  var form_node = JX.$(config.formID);
  var input_node = JX.$(config.inputID);
  var menu_node = JX.$(config.menuID);
  var button_node = JX.$(config.buttonID);
  var image_node = null;
  try {
    image_node = JX.$(config.imageID);
  } catch (ignored) {
    // The picture beside the form is not part of every layout.
  }

  var auto_mood = null;

  function get_auto() {
    if (auto_mood !== null && config.images[auto_mood]) {
      return auto_mood;
    }
    return config.none;
  }

  function get_effective() {
    return input_node.value || get_auto();
  }

  function set_picture(node, mood) {
    node.style.backgroundImage = 'url(' + config.images[mood] + ')';
  }

  function redraw() {
    var effective = get_effective();
    var title = config.chooseLabel + ': ' + config.names[effective];
    if (!input_node.value) {
      title += ' (' + config.automaticLabel + ')';
    }

    if (image_node) {
      set_picture(image_node, effective);
      image_node.title = title;
    }

    var button_picture = JX.DOM.scry(button_node, 'span')[0];
    set_picture(button_picture, effective);
    button_node.title = title;

    var options = JX.DOM.scry(menu_node, 'a', 'comment-mood-option');
    for (var ii = 0; ii < options.length; ii++) {
      var mood = JX.Stratcom.getData(options[ii]).mood;
      if (mood === '') {
        set_picture(JX.DOM.scry(options[ii], 'span')[0], get_auto());
      }
      JX.DOM.alterClass(
        options[ii],
        'phui-comment-mood-selected',
        mood === input_node.value);
    }
  }

  function toggle_menu(e) {
    e.kill();
    if (menu_node.style.display == 'none') {
      JX.DOM.show(menu_node);
    } else {
      JX.DOM.hide(menu_node);
    }
  }

  if (image_node) {
    JX.DOM.listen(image_node, 'click', null, toggle_menu);
  }
  JX.DOM.listen(button_node, 'click', null, toggle_menu);

  JX.DOM.listen(menu_node, 'click', 'comment-mood-option', function(e) {
    e.kill();
    input_node.value = e.getNodeData('comment-mood-option').mood;
    JX.DOM.hide(menu_node);
    redraw();

    // Refresh the preview: it shows the picture as well.
    JX.DOM.invoke(form_node, 'shouldRefresh');
  });

  // Comment actions report their values (behavior-comment-actions); an
  // action with a mood for its value preselects it.
  JX.DOM.listen(form_node, 'commentActionsChanged', null, function(e) {
    var actions = e.getData().actions || [];
    auto_mood = null;
    for (var ii = 0; ii < actions.length; ii++) {
      var map = actions[ii].moodMap || {};
      var value = actions[ii].value;
      if (typeof value == 'string' && map.hasOwnProperty(value)) {
        auto_mood = map[value];
        break;
      }
    }
    redraw();
  });

  redraw();
});
