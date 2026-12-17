<?php

/**
 * Edit type for @{class:PhabricatorEpochEditField}.
 *
 * Transactions fed by this field expect an @{class:AphrontFormDateControlValue}
 * as their new value. Web forms provide one, but Conduit provides an integer
 * epoch, which previously fataled in transaction validation. Wrap raw epochs
 * so both paths hand the same kind of value to the transaction.
 */
final class PhabricatorEpochEditType extends PhabricatorEditType {

  private $viewer;
  private $allowNull;

  public function setViewer(?PhabricatorUser $viewer) {
    $this->viewer = $viewer;
    return $this;
  }

  public function getViewer() {
    return $this->viewer;
  }

  public function setAllowNull($allow_null) {
    $this->allowNull = $allow_null;
    return $this;
  }

  public function getAllowNull() {
    return $this->allowNull;
  }

  public function generateTransactions(
    PhabricatorApplicationTransaction $template,
    array $spec) {

    $value = idx($spec, 'value');

    if (!($value instanceof AphrontFormDateControlValue)) {
      $value = AphrontFormDateControlValue::newFromEpoch(
        $this->getViewer(),
        $value);

      if ($this->getAllowNull()) {
        $value->setOptional(true);
        $value->setEnabled(!$value->isEmpty());
      }
    }

    $edit = $this->newTransaction($template)
      ->setNewValue($value);

    return array($edit);
  }

}
