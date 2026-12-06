<?php

final class ConfigVersionsConduitAPIMethod extends ConduitAPIMethod {

  public function getAPIMethodName() {
    return 'config.versions';
  }

  public function getMethodDescription() {
    return pht(
      'Versions of the libraries this server runs (as in the Config '.
      'console): for monitoring and for checking that a change is '.
      'deployed.');
  }

  public function getMethodDocumentation() {
    return pht(
      'Needs the "%s" capability of the Config application (administrators '.
      'by default). Each library has its commit ("version"), the commit '.
      'date as epoch, and, if it branched from a known upstream, that '.
      'remote and the branchpoint; unknown values are null.',
      pht('Can Query Library Versions'));
  }

  public function getApplication() {
    return PhabricatorApplication::getByClass(
      PhabricatorConfigApplication::class);
  }

  public function isReadOnlyAPI() {
    return true;
  }

  protected function defineParamTypes() {
    return array();
  }

  protected function defineReturnType() {
    return 'map<string, wild>';
  }

  protected function execute(ConduitAPIRequest $request) {
    $viewer = $request->getUser();
    PhabricatorPolicyFilter::requireCapability(
      $viewer,
      $this->getApplication(),
      PhabricatorConfigVersionsCapability::CAPABILITY);

    $libraries = array();
    $versions = PhabricatorConfigLibraryVersions::loadVersions();
    foreach ($versions as $name => $info) {
      $libraries[] = array(
        'name' => $name,
        'version' => $info['hash'],
        'epoch' => $info['epoch'] ? (int)$info['epoch'] : null,
        'upstream' => $info['upstream'],
        'branchpoint' => $info['branchpoint'],
      );
    }

    return array(
      'libraries' => $libraries,
      'php' => phpversion(),
    );
  }

}
