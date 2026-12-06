<?php

final class PhabricatorConfigVersionsCapability
  extends PhabricatorPolicyCapability {

  const CAPABILITY = 'config.versions';

  public function getCapabilityName() {
    return pht('Can Query Library Versions');
  }

  public function describeCapabilityRejection() {
    return pht('You do not have permission to query library versions.');
  }

}
