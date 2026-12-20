<?php

abstract class PhabricatorEditEngineCommentAction extends Phobject {

  private $key;
  private $label;
  private $value;
  private $initialValue;
  private $order;
  private $groupKey;
  private $conflictKey;
  private $submitButtonText;
  private $moodMap = array();

  /**
   * @return string Type of the control, for example 'checkboxes', 'points',
   *   'remarkup', 'select', 'static', 'tokenizer', etc.
   */
  abstract public function getPHUIXControlType();

  /**
   * @return array
   */
  abstract public function getPHUIXControlSpecification();

  public function setKey($key) {
    $this->key = $key;
    return $this;
  }

  public function getKey() {
    return $this->key;
  }

  /**
   * @param map<string, string> $mood_map Value => mood key, see
   *   PhabricatorEditField::setCommentActionMoodMap().
   * @return $this
   */
  public function setMoodMap(array $mood_map) {
    $this->moodMap = $mood_map;
    return $this;
  }

  public function getMoodMap() {
    return $this->moodMap;
  }

  public function setGroupKey($group_key) {
    $this->groupKey = $group_key;
    return $this;
  }

  public function getGroupKey() {
    return $this->groupKey;
  }

  public function setConflictKey($conflict_key) {
    $this->conflictKey = $conflict_key;
    return $this;
  }

  public function getConflictKey() {
    return $this->conflictKey;
  }

  public function setLabel($label) {
    $this->label = $label;
    return $this;
  }

  public function getLabel() {
    return $this->label;
  }

  public function setValue($value) {
    $this->value = $value;
    return $this;
  }

  public function getValue() {
    return $this->value;
  }

  public function setOrder($order) {
    $this->order = $order;
    return $this;
  }

  public function getOrder() {
    return $this->order;
  }

  public function getSortVector() {
    return id(new PhutilSortVector())
      ->addInt($this->getOrder());
  }

  public function setInitialValue($initial_value) {
    $this->initialValue = $initial_value;
    return $this;
  }

  public function getInitialValue() {
    return $this->initialValue;
  }

  public function setSubmitButtonText($text) {
    $this->submitButtonText = $text;
    return $this;
  }

  public function getSubmitButtonText() {
    return $this->submitButtonText;
  }

}
