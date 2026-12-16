<?php

final class PhrequentSearchEngine extends PhabricatorApplicationSearchEngine {

  public function getResultTypeDescription() {
    return pht('Phrequent Time');
  }

  public function getApplicationClassName() {
    return PhabricatorPhrequentApplication::class;
  }

  public function getPageSize(PhabricatorSavedQuery $saved) {
    return $saved->getParameter('limit', 1000);
  }

  public function newQuery() {
    return id(new PhrequentUserTimeQuery())
      ->needPreemptingEvents(true);
  }

  protected function buildCustomSearchFields() {
    return array(
      id(new PhabricatorUsersSearchField())
        ->setLabel(pht('Users'))
        ->setKey('userPHIDs')
        ->setAliases(array('users', 'user'))
        ->setDescription(pht('Find time tracked by these users.')),
      id(new PhabricatorPHIDsSearchField())
        ->setLabel(pht('Objects'))
        ->setKey('objectPHIDs')
        ->setAliases(array('objects', 'object'))
        ->setDescription(pht('Find time tracked on these objects.')),
      id(new PhabricatorSearchThreeStateField())
        ->setLabel(pht('Ended'))
        ->setKey('ended')
        ->setOptions(
          pht('Show All'),
          pht('Show Only Ended'),
          pht('Show Only Running'))
        ->setDescription(
          pht(
            'Pass true to find only time blocks which have ended, or false '.
            'to find only time blocks which are still running.')),
      id(new PhabricatorSearchDateField())
        ->setLabel(pht('Started After'))
        ->setKey('startedStart')
        ->setDescription(
          pht('Find time blocks which started at or after this time.')),
      id(new PhabricatorSearchDateField())
        ->setLabel(pht('Started Before'))
        ->setKey('startedEnd')
        ->setDescription(
          pht('Find time blocks which started at or before this time.')),
    );
  }

  protected function willUseSavedQuery(PhabricatorSavedQuery $saved) {
    // Older saved queries stored "ended" as one of the "ENDED_*" constants.
    $ended = $saved->getParameter('ended');
    if (is_int($ended) || (is_string($ended) && ctype_digit($ended))) {
      switch ((int)$ended) {
        case PhrequentUserTimeQuery::ENDED_YES:
          $ended = true;
          break;
        case PhrequentUserTimeQuery::ENDED_NO:
          $ended = false;
          break;
        default:
          $ended = null;
          break;
      }
      $saved->setParameter('ended', $ended);
    }
  }

  protected function buildQueryFromParameters(array $map) {
    $query = $this->newQuery();

    if ($map['userPHIDs']) {
      $query->withUserPHIDs($map['userPHIDs']);
    }

    if ($map['objectPHIDs']) {
      $query->withObjectPHIDs($map['objectPHIDs']);
    }

    if ($map['ended'] !== null) {
      if ($map['ended']) {
        $query->withEnded(PhrequentUserTimeQuery::ENDED_YES);
      } else {
        $query->withEnded(PhrequentUserTimeQuery::ENDED_NO);
      }
    }

    if ($map['startedStart'] !== null || $map['startedEnd'] !== null) {
      $query->withDateStartedBetween(
        $map['startedStart'],
        $map['startedEnd']);
    }

    return $query;
  }

  protected function getURI($path) {
    return '/phrequent/'.$path;
  }

  protected function getBuiltinQueryNames() {
    return array(
      'tracking' => pht('Currently Tracking'),
      'all' => pht('All Tracked'),
    );
  }

  public function buildSavedQueryFromBuiltin($query_key) {
    $query = $this->newSavedQuery();
    $query->setQueryKey($query_key);

    switch ($query_key) {
      case 'all':
        return $query;
      case 'tracking':
        return $query
          ->setParameter('ended', false);
    }

    return parent::buildSavedQueryFromBuiltin($query_key);
  }

  protected function getRequiredHandlePHIDsForResultList(
    array $usertimes,
    PhabricatorSavedQuery $query) {
    return array_mergev(
      array(
        mpull($usertimes, 'getUserPHID'),
        array_filter(mpull($usertimes, 'getObjectPHID')),
      ));
  }

  /**
   * @param array<PhrequentUserTime> $usertimes
   * @param PhabricatorSavedQuery $query
   * @param array<PhabricatorObjectHandle> $handles
   */
  protected function renderResultList(
    array $usertimes,
    PhabricatorSavedQuery $query,
    array $handles) {
    assert_instances_of($usertimes, PhrequentUserTime::class);
    $viewer = $this->requireViewer();
    $now = PhabricatorTime::getNow();

    $view = id(new PHUIObjectItemListView())
      ->setUser($viewer);

    foreach ($usertimes as $usertime) {
      $item = id(new PHUIObjectItemView())
        ->setViewer($viewer);
      if ($usertime->getObjectPHID() === null) {
        $item->setHeader($usertime->getNote());
      } else {
        $obj = $handles[$usertime->getObjectPHID()];
        $item->setHeader($obj->getLinkName());
        $item->setHref($obj->getURI());
      }
      $item->setObject($usertime);

      $item->addByline(
        pht(
          'Tracked: %s',
          $handles[$usertime->getUserPHID()]->renderLink()));

      $started_date = phabricator_date($usertime->getDateStarted(), $viewer);
      $item->addIcon('none', $started_date);

      $time_spent = $usertime->getTimeSpent($now);

      $time_spent = $time_spent == 0 ? 'none' :
        phutil_format_relative_time_detailed($time_spent);

      if ($usertime->getDateEnded() !== null) {
        $item->addAttribute(
          pht(
            'Tracked %s',
            $time_spent));
        $item->addAttribute(
          pht(
            'Ended on %s',
            phabricator_datetime($usertime->getDateEnded(), $viewer)));
      } else {
        $item->addAttribute(
          pht(
            'Tracked %s so far',
            $time_spent));
        if ($usertime->getObjectPHID() !== null &&
            $usertime->getUserPHID() === $viewer->getPHID()) {
          $item->addAction(
            id(new PHUIListItemView())
              ->setIcon('fa-stop')
              ->addSigil('phrequent-stop-tracking')
              ->setWorkflow(true)
              ->setRenderNameAsTooltip(true)
              ->setName(pht('Stop'))
              ->setHref(
                '/phrequent/track/stop/'.
                $usertime->getObjectPHID().'/'));
        }
        $item->setStatusIcon('fa-clock-o green');
      }

      $view->addItem($item);
    }

    $result = new PhabricatorApplicationSearchResultView();

    if ($usertimes) {
      $result->setContent(
        array(
          $this->renderSummary($usertimes, $handles, $now),
          $view,
        ));
    } else {
      $result->setObjectList($view);
    }

    return $result;
  }

  /**
   * Summarize the tracked time by user and by month.
   *
   * Months are taken from the start of each time block, in the viewer's
   * timezone. Durations exclude time where the block was preempted by work
   * on another object, like the "Time Spent" panel does.
   *
   * @param array<PhrequentUserTime> $usertimes
   * @param array<PhabricatorObjectHandle> $handles
   * @param int $now
   */
  private function renderSummary(array $usertimes, array $handles, $now) {
    $viewer = $this->requireViewer();

    $user_phids = array();
    $months = array();
    $cells = array();
    $user_totals = array();
    $month_totals = array();
    $total = 0;

    foreach ($usertimes as $usertime) {
      $user_phid = $usertime->getUserPHID();
      $month = phabricator_format_local_time(
        $usertime->getDateStarted(),
        $viewer,
        'Y-m');
      $spent = (int)$usertime->getTimeSpent($now);

      $user_phids[$user_phid] = true;
      $months[$month] = true;

      if (!isset($cells[$month][$user_phid])) {
        $cells[$month][$user_phid] = 0;
      }
      $cells[$month][$user_phid] += $spent;

      $user_totals[$user_phid] = idx($user_totals, $user_phid, 0) + $spent;
      $month_totals[$month] = idx($month_totals, $month, 0) + $spent;
      $total += $spent;
    }

    $months = array_keys($months);
    sort($months);
    $user_phids = array_keys($user_phids);

    $rows = array();
    foreach ($months as $month) {
      $row = array($month);
      foreach ($user_phids as $user_phid) {
        $row[] = $this->formatSummaryDuration(
          idx($cells[$month], $user_phid, 0));
      }
      $row[] = $this->formatSummaryDuration($month_totals[$month]);
      $rows[] = $row;
    }

    $row = array(pht('Total'));
    foreach ($user_phids as $user_phid) {
      $row[] = $this->formatSummaryDuration($user_totals[$user_phid]);
    }
    $row[] = $this->formatSummaryDuration($total);
    $rows[] = $row;

    $headers = array(pht('Month'));
    $classes = array('pri');
    foreach ($user_phids as $user_phid) {
      $headers[] = $handles[$user_phid]->renderLink();
      $classes[] = 'right';
    }
    $headers[] = pht('Total');
    $classes[] = 'right';

    $row_classes = array_fill(0, count($rows), null);
    $row_classes[count($rows) - 1] = 'highlighted';

    $table = id(new AphrontTableView($rows))
      ->setHeaders($headers)
      ->setColumnClasses($classes)
      ->setRowClasses($row_classes);

    return id(new PHUIObjectBoxView())
      ->setHeaderText(pht('Summary'))
      ->setBackground(PHUIObjectBoxView::WHITE_CONFIG)
      ->setTable($table);
  }

  private function formatSummaryDuration($seconds) {
    if (!$seconds) {
      return '-';
    }
    $hours = (int)floor($seconds / 3600);
    $minutes = (int)floor(($seconds % 3600) / 60);
    return pht('%s h', sprintf('%d:%02d', $hours, $minutes));
  }

}
