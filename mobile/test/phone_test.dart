import 'package:flutter_test/flutter_test.dart';
import 'package:ironworks_app/core/phone.dart';

void main() {
  // Reserved synthetic numbers only (CLAUDE.md §5).
  group('PhoneNumbers.normalize', () {
    for (final input in ['0700001234', '070 000 1234', '070-000-1234', '+94 70 000 1234', '0094700001234', '94700001234', '700001234']) {
      test('accepts $input', () => expect(PhoneNumbers.normalize(input), '+94700001234'));
    }
    for (final input in ['0112345678', '0700012', '07000012345', '+447000012345', 'abc', '']) {
      test('rejects "$input"', () => expect(PhoneNumbers.normalize(input), isNull));
    }
  });

  test('display formats for reading back to the user', () {
    expect(PhoneNumbers.display('+94700001234'), '070 000 1234');
  });
}
