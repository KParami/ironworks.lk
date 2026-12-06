import 'dart:math';

/// Idempotency-Key for create requests (API-07): one key per user action, reused on retry,
/// so pressing "Create" twice or retrying after a dropped connection never creates duplicates.
class IdempotencyKey {
  IdempotencyKey() : value = _generate();

  final String value;

  Map<String, String> get header => {'Idempotency-Key': value};

  static String _generate() {
    const chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    final rnd = Random.secure();
    return List.generate(32, (_) => chars[rnd.nextInt(chars.length)]).join();
  }
}
