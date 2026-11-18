class Employee {
  final int id;
  final String employeeCode;
  final String name;
  final String? position;
  final String? photoUrl;
  final bool faceRegistered;
  final List<double>? faceDescriptor;
  final String? attendancePin;

  Employee({
    required this.id,
    required this.employeeCode,
    required this.name,
    this.position,
    this.photoUrl,
    this.faceRegistered = false,
    this.faceDescriptor,
    this.attendancePin,
  });

  factory Employee.fromJson(Map<String, dynamic> json) {
    return Employee(
      id: json['id'],
      employeeCode: json['employee_code'] ?? '',
      name: json['name'] ?? '',
      position: json['position'],
      photoUrl: json['photo'],
      faceRegistered: json['face_registered'] ?? false,
      faceDescriptor: json['face_descriptor'] != null
          ? List<double>.from(json['face_descriptor'])
          : null,
      attendancePin: json['attendance_pin'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'employee_code': employeeCode,
      'name': name,
      'position': position,
      'photo': photoUrl,
      'face_registered': faceRegistered,
      'face_descriptor': faceDescriptor,
    };
  }
}

class AttendanceLog {
  final int? id;
  final int employeeId;
  final String employeeName;
  final DateTime date;
  final String? checkIn;
  final String? checkOut;
  final String status;
  final int? lateMinutes;
  final bool isSynced;

  AttendanceLog({
    this.id,
    required this.employeeId,
    required this.employeeName,
    required this.date,
    this.checkIn,
    this.checkOut,
    this.status = 'present',
    this.lateMinutes,
    this.isSynced = false,
  });

  factory AttendanceLog.fromJson(Map<String, dynamic> json) {
    return AttendanceLog(
      id: json['id'],
      employeeId: json['employee_id'],
      employeeName: json['employee']?['name'] ?? '',
      date: DateTime.parse(json['date']),
      checkIn: json['check_in'],
      checkOut: json['check_out'],
      status: json['status'] ?? 'present',
      lateMinutes: json['late_minutes'],
      isSynced: json['is_synced'] ?? true,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'employee_id': employeeId,
      'date': date.toIso8601String().split('T')[0],
      'check_in': checkIn,
      'check_out': checkOut,
      'status': status,
      'late_minutes': lateMinutes,
      'is_synced': isSynced,
    };
  }
}
