<?php

final class PhrequentCurtainExtension
  extends PHUICurtainExtension {

  const EXTENSIONKEY = 'phrequent.time';

  public function shouldEnableForObject($object) {
    return ($object instanceof PhrequentTrackableInterface);
  }

  public function getExtensionApplicationClass() {
    return PhabricatorPhrequentApplication::class;
  }

  public function buildCurtainPanel($object) {
    $viewer = $this->getViewer();

    $events = id(new PhrequentUserTimeQuery())
      ->setViewer($viewer)
      ->withObjectPHIDs(array($object->getPHID()))
      ->needPreemptingEvents(true)
      ->execute();
    $event_groups = mgroup($events, 'getUserPHID');

    if (!$events) {
      return;
    }

    $handles = $viewer->loadHandles(array_keys($event_groups));
    $status_view = new PHUIStatusListView();
    $now = PhabricatorTime::getNow();

    foreach ($event_groups as $user_phid => $event_group) {
      $item = new PHUIStatusItemView();
      $item->setTarget($handles[$user_phid]->renderLink());

      $state = 'stopped';
      foreach ($event_group as $event) {
        if ($event->getDateEnded() === null) {
          if ($event->isPreempted()) {
            $state = 'suspended';
          } else {
            $state = 'active';
            break;
          }
        }
      }

      switch ($state) {
        case 'active':
          $item->setIcon(
            PHUIStatusItemView::ICON_CLOCK,
            'green',
            pht('Working Now'));
          break;
        case 'suspended':
          $item->setIcon(
            PHUIStatusItemView::ICON_CLOCK,
            'yellow',
            pht('Interrupted'));
          break;
        case 'stopped':
          $item->setIcon(
            PHUIStatusItemView::ICON_CLOCK,
            'bluegrey',
            pht('Not Working Now'));
          break;
      }

      $block = new PhrequentTimeBlock($event_group);

      $duration = $block->getTimeSpentOnObject(
        $object->getPHID(),
        $now);

      $duration_display = phutil_format_relative_time_detailed(
        $duration,
        $levels = 3);

      $item->setNote(
        phutil_tag(
          'a',
          array(
            'href' => $this->getTimeLogURI($object, $user_phid),
          ),
          $duration_display));

      $status_view->addItem($item);
    }

    $log_link = phutil_tag(
      'div',
      array(
        'class' => 'mlt',
      ),
      phutil_tag(
        'a',
        array(
          'href' => $this->getTimeLogURI($object, null),
        ),
        pht('View Time Log')));

    return $this->newPanel()
      ->setHeaderText(pht('Time Spent'))
      ->setOrder(40000)
      ->appendChild($status_view)
      ->appendChild($log_link);
  }

  private function getTimeLogURI($object, $user_phid) {
    $uri = id(new PhutilURI('/phrequent/'))
      ->replaceQueryParam('objectPHIDs', $object->getPHID());

    if ($user_phid !== null) {
      $uri->replaceQueryParam('userPHIDs', $user_phid);
    }

    return (string)$uri;
  }

}
