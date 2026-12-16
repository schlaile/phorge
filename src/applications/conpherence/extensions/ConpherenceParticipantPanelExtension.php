<?php

/**
 * Adds a panel below the participant list of a room. Applications use it
 * to show what belongs to a room without changing Conpherence: for
 * example who is present in it right now.
 *
 * A panel is built for every viewer of the room, also on the updates the
 * page loads while it is open, so it should be cheap. It returns null to
 * show nothing.
 */
abstract class ConpherenceParticipantPanelExtension extends Phobject {

  final public function getExtensionKey() {
    return $this->getPhobjectClassConstant('PANELKEY');
  }

  /**
   * Panels are shown in ascending order.
   */
  public function getPanelOrder() {
    return 1000;
  }

  /**
   * Whether the panel applies to this room at all (for example only to
   * rooms an application is configured for).
   */
  public function isPanelEnabled(
    PhabricatorUser $viewer,
    ConpherenceThread $conpherence) {
    return true;
  }

  /**
   * @return wild|null The panel's content (rendered below a header with
   *   @{method:getPanelTitle}), or null for no panel.
   */
  abstract public function buildPanel(
    PhabricatorUser $viewer,
    ConpherenceThread $conpherence);

  abstract public function getPanelTitle(
    PhabricatorUser $viewer,
    ConpherenceThread $conpherence);

  final public static function getAllExtensions() {
    return id(new PhutilClassMapQuery())
      ->setAncestorClass(__CLASS__)
      ->setUniqueMethod('getExtensionKey')
      ->setSortMethod('getPanelOrder')
      ->execute();
  }

  /**
   * The panels of all extensions for a room, in their order.
   *
   * @return list<wild>
   */
  final public static function renderPanels(
    PhabricatorUser $viewer,
    ConpherenceThread $conpherence) {
    $panels = array();
    foreach (self::getAllExtensions() as $extension) {
      if (!$extension->isPanelEnabled($viewer, $conpherence)) {
        continue;
      }
      $content = $extension->buildPanel($viewer, $conpherence);
      if ($content === null) {
        continue;
      }
      $header = id(new PHUIHeaderView())
        ->setHeader($extension->getPanelTitle($viewer, $conpherence))
        ->addClass('widgets-header');
      $panels[] = phutil_tag(
        'div',
        array(
          'class' => 'conpherence-participant-panel',
        ),
        array(
          $header,
          $content,
        ));
    }
    return $panels;
  }

}
