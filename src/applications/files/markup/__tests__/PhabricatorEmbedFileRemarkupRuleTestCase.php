<?php

final class PhabricatorEmbedFileRemarkupRuleTestCase
  extends PhabricatorTestCase {

  public function testFunctionKeysAreNotFileReferences() {
    $cases = array(
      'Press F1 or F12 to continue.' => array(array(), array()),
      'F24 is the last function key.' => array(array(), array()),
      'See F25 and F100.' => array(array(), array('25', '100')),
      'Embed {F3} explicitly.' => array(array('3'), array()),
      'Embed {F3, size=full} with options.' => array(array('3'), array()),
      // Extraction runs both patterns over the raw text; when rendering, the
      // embed is replaced first and the plain reference never sees it.
      '{F1234}' => array(array('1234'), array('1234')),
    );

    foreach ($cases as $input => $expect) {
      $rule = new PhabricatorEmbedFileRemarkupRule();
      $matches = $rule->extractReferences($input);
      $actual = array(
        ipull($matches['embed'], 'id'),
        ipull($matches['ref'], 'id'),
      );
      $this->assertEqual($expect, $actual, $input);
    }
  }

}
