<?php

final class PhrequentUserTime extends PhrequentDAO
  implements
    PhabricatorPolicyInterface,
    PhabricatorConduitResultInterface {

  protected $userPHID;
  protected $objectPHID;
  protected $note;
  protected $dateStarted;
  protected $dateEnded;

  private $preemptingEvents = self::ATTACHABLE;

  protected function getConfiguration() {
    return array(
      self::CONFIG_COLUMN_SCHEMA => array(
        'objectPHID' => 'phid?',
        'note' => 'text?',
        'dateStarted' => 'epoch',
        'dateEnded' => 'epoch?',
      ),
    ) + parent::getConfiguration();
  }

  public function getCapabilities() {
    return array(
      PhabricatorPolicyCapability::CAN_VIEW,
    );
  }

  public function getPolicy($capability) {
    $policy = PhabricatorPolicies::POLICY_NOONE;

    switch ($capability) {
      case PhabricatorPolicyCapability::CAN_VIEW:
        // Since it's impossible to perform any meaningful computations with
        // time if a user can't view some of it, visibility on tracked time is
        // unrestricted. If we eventually lock it down, it should be per-user.
        // (This doesn't mean that users can see tracked objects.)
        return PhabricatorPolicies::getMostOpenPolicy();
    }

    return $policy;
  }

  public function hasAutomaticCapability($capability, PhabricatorUser $viewer) {
    return ($viewer->getPHID() == $this->getUserPHID());
  }


  public function describeAutomaticCapability($capability) {
    return null;
  }

  public function attachPreemptingEvents(array $events) {
    $this->preemptingEvents = $events;
    return $this;
  }

  public function getPreemptingEvents() {
    return $this->assertAttached($this->preemptingEvents);
  }

  /**
   * Time spent on the tracked object during this block, in seconds.
   *
   * Requires preempting events: time where work on another object
   * interrupted this block is not counted.
   *
   * @param int $now Epoch used as the end of blocks which are still running.
   * @return int
   */
  public function getTimeSpent($now) {
    $block = new PhrequentTimeBlock(array($this));
    return (int)$block->getTimeSpentOnObject($this->getObjectPHID(), $now);
  }

  public function isPreempted() {
    if ($this->getDateEnded() !== null) {
      return false;
    }
    foreach ($this->getPreemptingEvents() as $event) {
      if ($event->getDateEnded() === null &&
          $event->getObjectPHID() != $this->getObjectPHID()) {
        return true;
      }
    }
    return false;
  }


/* -(  PhabricatorConduitResultInterface  )---------------------------------- */


  public function getFieldSpecificationsForConduit() {
    return array(
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('userPHID')
        ->setType('phid')
        ->setDescription(pht('User who tracked the time.')),
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('objectPHID')
        ->setType('phid?')
        ->setDescription(pht('Object the time was tracked on, if any.')),
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('note')
        ->setType('string?')
        ->setDescription(pht('Note attached to the time block.')),
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('dateStarted')
        ->setType('int')
        ->setDescription(pht('Epoch timestamp when tracking started.')),
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('dateEnded')
        ->setType('int?')
        ->setDescription(
          pht(
            'Epoch timestamp when tracking ended, or null if it is still '.
            'running.')),
      id(new PhabricatorConduitSearchFieldSpecification())
        ->setKey('duration')
        ->setType('int')
        ->setDescription(
          pht(
            'Seconds spent on the object, excluding time where work on '.
            'another object interrupted this block. Running blocks are '.
            'counted up to now.')),
    );
  }

  public function getFieldValuesForConduit() {
    $date_ended = $this->getDateEnded();
    if ($date_ended !== null) {
      $date_ended = (int)$date_ended;
    }

    return array(
      'userPHID' => $this->getUserPHID(),
      'objectPHID' => $this->getObjectPHID(),
      'note' => $this->getNote(),
      'dateStarted' => (int)$this->getDateStarted(),
      'dateEnded' => $date_ended,
      'duration' => $this->getTimeSpent(PhabricatorTime::getNow()),
    );
  }

  public function getConduitSearchAttachments() {
    return array();
  }

}
