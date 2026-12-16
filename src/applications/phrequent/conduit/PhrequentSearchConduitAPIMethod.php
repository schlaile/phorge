<?php

final class PhrequentSearchConduitAPIMethod
  extends PhabricatorSearchEngineAPIMethod {

  public function getAPIMethodName() {
    return 'phrequent.search';
  }

  public function newSearchEngine() {
    return new PhrequentSearchEngine();
  }

  public function getMethodSummary() {
    return pht('Read information about tracked time.');
  }

}
