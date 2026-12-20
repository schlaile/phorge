<?php

/**
 * A fixed set of moods a user (often a bot) may have a picture for, besides
 * the profile picture. Applications pick a mood by key; without a picture
 * for it, the profile picture shows. The keys are fixed and English so they
 * mean the same everywhere; the names are translated.
 */
final class PhabricatorUserMood extends Phobject {

  const HAPPY = 'happy';
  const PLEASED = 'pleased';
  const THINKING = 'thinking';
  const BUSY = 'busy';
  const GRUMPY = 'grumpy';
  const WORRIED = 'worried';
  const ANGRY = 'angry';
  const SURPRISED = 'surprised';
  const SLEEPING = 'sleeping';
  const FACEPALM = 'facepalm';
  const DISCARDING = 'discarding';

  /**
   * Not a mood: an explicit choice of the profile picture. Stored like a
   * mood where someone chose one (transaction metadata "mail.mood"), so it
   * wins over a mood an application would pick by itself.
   */
  const NONE = 'none';

  /**
   * @return map<string, map<string, string>> key => name, description
   */
  public static function getMoods() {
    return array(
      self::HAPPY => array(
        'name' => pht('Happy'),
        'description' => pht('Something worked out.'),
      ),
      self::PLEASED => array(
        'name' => pht('Pleased'),
        'description' => pht('Content, approving.'),
      ),
      self::THINKING => array(
        'name' => pht('Thinking'),
        'description' => pht('Still considering.'),
      ),
      self::BUSY => array(
        'name' => pht('Busy'),
        'description' => pht('At work right now.'),
      ),
      self::GRUMPY => array(
        'name' => pht('Grumpy'),
        'description' => pht('Not satisfied.'),
      ),
      self::WORRIED => array(
        'name' => pht('Worried'),
        'description' => pht('Something is wrong.'),
      ),
      self::ANGRY => array(
        'name' => pht('Angry'),
        'description' => pht('A serious problem.'),
      ),
      self::SURPRISED => array(
        'name' => pht('Surprised'),
        'description' => pht('Did not expect that.'),
      ),
      self::SLEEPING => array(
        'name' => pht('Sleeping'),
        'description' => pht('Inactive or away.'),
      ),
      self::FACEPALM => array(
        'name' => pht('Facepalm'),
        'description' => pht('That already existed.'),
      ),
      self::DISCARDING => array(
        'name' => pht('Discarding'),
        'description' => pht('Out with it.'),
      ),
    );
  }

  public static function isValidMood($key) {
    return isset(self::getMoods()[$key]);
  }

  /**
   * @return bool True for a mood key or NONE (see there).
   */
  public static function isValidChoice($key) {
    return ($key === self::NONE) || self::isValidMood($key);
  }

  public static function getMoodName($key) {
    return idx(idx(self::getMoods(), $key, array()), 'name', $key);
  }

}
