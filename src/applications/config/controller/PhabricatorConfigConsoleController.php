<?php

final class PhabricatorConfigConsoleController
  extends PhabricatorConfigController {

  public function handleRequest(AphrontRequest $request) {
    $viewer = $request->getViewer();

    $menu = id(new PHUIObjectItemListView())
      ->setViewer($viewer)
      ->setBig(true);

    $menu->addItem(
      id(new PHUIObjectItemView())
        ->setHeader(pht('Settings'))
        ->setHref($this->getApplicationURI('settings/'))
        ->setImageIcon('fa-wrench')
        ->setClickable(true)
        ->addAttribute(
          pht(
            'Review and modify configuration settings.')));

    $menu->addItem(
      id(new PHUIObjectItemView())
        ->setHeader(pht('Setup Issues'))
        ->setHref($this->getApplicationURI('issue/'))
        ->setImageIcon('fa-exclamation-triangle')
        ->setClickable(true)
        ->addAttribute(
          pht(
            'Show unresolved issues with setup and configuration.')));

    $menu->addItem(
      id(new PHUIObjectItemView())
        ->setHeader(pht('Services'))
        ->setHref($this->getApplicationURI('cluster/databases/'))
        ->setImageIcon('fa-server')
        ->setClickable(true)
        ->addAttribute(
          pht(
            'View status information for databases, caches, repositories, '.
            'and other services.')));

    $menu->addItem(
      id(new PHUIObjectItemView())
        ->setHeader(pht('Extensions/Modules'))
        ->setHref($this->getApplicationURI('module/'))
        ->setImageIcon('fa-gear')
        ->setClickable(true)
        ->addAttribute(
          pht(
            'Show installed extensions and modules.')));

    $crumbs = $this->buildApplicationCrumbs()
      ->addTextCrumb(pht('Console'))
      ->setBorder(true);

    $box = id(new PHUIObjectBoxView())
      ->setHeaderText(pht('Configuration'))
      ->setBackground(PHUIObjectBoxView::WHITE_CONFIG)
      ->setObjectList($menu);

    $versions = $this->newLibraryVersionTable();
    $binary_versions = $this->newBinaryVersionTable();

    $launcher_view = id(new PHUILauncherView())
      ->appendChild($box)
      ->appendChild($versions)
      ->appendChild($binary_versions);

    $view = id(new PHUITwoColumnView())
      ->setFooter($launcher_view);

    return $this->newPage()
      ->setTitle(pht('Configuration'))
      ->setCrumbs($crumbs)
      ->appendChild($view);
  }

  public function newLibraryVersionTable() {
    $viewer = $this->getViewer();

    $versions = PhabricatorConfigLibraryVersions::loadVersions();

    $rows = array();
    foreach ($versions as $name => $info) {
      $branchpoint = $info['branchpoint'];
      if (phutil_nonempty_string($branchpoint)) {
        $branchpoint = substr($branchpoint, 0, 12);
      } else {
        $branchpoint = null;
      }

      $version = $info['hash'];
      if (phutil_nonempty_string($version)) {
        $version = substr($version, 0, 12);
      } else {
        $version = pht('Unknown');
      }


      $epoch = $info['epoch'];
      if ($epoch) {
        $epoch = phabricator_date($epoch, $viewer);
      } else {
        $epoch = null;
      }

      $rows[] = array(
        $name,
        $version,
        $epoch,
        $branchpoint,
      );
    }

    $table_view = id(new AphrontTableView($rows))
      ->setHeaders(
        array(
          pht('Library'),
          pht('Version'),
          pht('Date'),
          pht('Branchpoint'),
        ))
      ->setColumnClasses(
        array(
          'pri',
          null,
          null,
          'wide',
        ));

    return id(new PHUIObjectBoxView())
      ->setHeaderText(pht('Version Information'))
      ->setBackground(PHUIObjectBoxView::BLUE_PROPERTY)
      ->appendChild($table_view);
  }

  private function newBinaryVersionTable() {
    $rows = array();

    $rows[] = array(
      'php',
      phpversion(),
      php_sapi_name(),
    );

    $binaries = PhutilBinaryAnalyzer::getAllBinaries();
    foreach ($binaries as $binary) {
      if (!$binary->isBinaryAvailable()) {
        $binary_version = pht('Not Available');
        $binary_path = null;
      } else {
        $binary_version = $binary->getBinaryVersion();
        $binary_path = $binary->getBinaryPath();
      }

      $rows[] = array(
        $binary->getBinaryName(),
        $binary_version,
        $binary_path,
      );
    }

    $table_view = id(new AphrontTableView($rows))
      ->setHeaders(
        array(
          pht('Binary'),
          pht('Version'),
          pht('Path'),
        ))
      ->setColumnClasses(
        array(
          'pri',
          null,
          'wide',
        ));

    return id(new PHUIObjectBoxView())
      ->setHeaderText(pht('Other Version Information'))
      ->setBackground(PHUIObjectBoxView::BLUE_PROPERTY)
      ->appendChild($table_view);
  }

}
