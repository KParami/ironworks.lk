/// Client-side check for Sri Lankan mobile numbers (mirrors the server rule in
/// backend/app/Domain/Identity/Support/PhoneNumber.php). The server stays authoritative.
class PhoneNumbers {
  const PhoneNumbers._();

  /// Returns +947XXXXXXXX, or null if the input is not a Sri Lankan mobile number.
  static String? normalize(String raw) {
    final digits = raw.trim().replaceAll(RegExp(r'[\s\-().]'), '');
    String national;
    if (digits.startsWith('+94')) {
      national = digits.substring(3);
    } else if (digits.startsWith('0094')) {
      national = digits.substring(4);
    } else if (digits.startsWith('94') && digits.length == 11) {
      national = digits.substring(2);
    } else if (digits.startsWith('0')) {
      national = digits.substring(1);
    } else {
      national = digits;
    }
    if (!RegExp(r'^7[0-9]{8}$').hasMatch(national)) {
      return null;
    }
    return '+94$national';
  }

  /// +94700000001 -> 070 000 0001 (for showing back to the user).
  static String display(String e164) {
    if (!e164.startsWith('+94') || e164.length != 12) {
      return e164;
    }
    final n = '0${e164.substring(3)}';
    return '${n.substring(0, 3)} ${n.substring(3, 6)} ${n.substring(6)}';
  }
}
