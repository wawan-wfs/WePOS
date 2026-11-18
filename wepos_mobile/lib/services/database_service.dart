import 'package:sqflite/sqflite.dart';
import 'package:path/path.dart';
import 'dart:convert';

class DatabaseService {
  static final DatabaseService _instance = DatabaseService._internal();
  factory DatabaseService() => _instance;
  DatabaseService._internal();

  Database? _database;

  Future<Database> get database async {
    if (_database != null) return _database!;
    _database = await _initDatabase();
    return _database!;
  }

  Future<Database> _initDatabase() async {
    String path = join(await getDatabasesPath(), 'wepos_mobile.db');
    return await openDatabase(path, version: 1, onCreate: _onCreate);
  }

  Future<void> _onCreate(Database db, int version) async {
    // Products cache
    await db.execute('''
      CREATE TABLE products (
        id INTEGER PRIMARY KEY,
        data TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )
    ''');

    // Categories cache
    await db.execute('''
      CREATE TABLE categories (
        id INTEGER PRIMARY KEY,
        data TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )
    ''');

    // Offline orders
    await db.execute('''
      CREATE TABLE offline_orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_number TEXT NOT NULL,
        data TEXT NOT NULL,
        is_synced INTEGER DEFAULT 0,
        created_at TEXT NOT NULL
      )
    ''');

    // Offline attendance
    await db.execute('''
      CREATE TABLE offline_attendance (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        employee_id INTEGER NOT NULL,
        mode TEXT NOT NULL,
        timestamp TEXT NOT NULL,
        is_synced INTEGER DEFAULT 0
      )
    ''');

    // Employees cache
    await db.execute('''
      CREATE TABLE employees (
        id INTEGER PRIMARY KEY,
        data TEXT NOT NULL,
        updated_at TEXT NOT NULL
      )
    ''');
  }

  // Products
  Future<void> cacheProducts(List<Map<String, dynamic>> products) async {
    final db = await database;
    await db.delete('products');
    for (var product in products) {
      await db.insert('products', {
        'id': product['id'],
        'data': jsonEncode(product),
        'updated_at': DateTime.now().toIso8601String(),
      });
    }
  }

  Future<List<Map<String, dynamic>>> getCachedProducts() async {
    final db = await database;
    final results = await db.query('products');
    return results
        .map((e) => jsonDecode(e['data'] as String) as Map<String, dynamic>)
        .toList();
  }

  // Categories
  Future<void> cacheCategories(List<Map<String, dynamic>> categories) async {
    final db = await database;
    await db.delete('categories');
    for (var category in categories) {
      await db.insert('categories', {
        'id': category['id'],
        'data': jsonEncode(category),
        'updated_at': DateTime.now().toIso8601String(),
      });
    }
  }

  Future<List<Map<String, dynamic>>> getCachedCategories() async {
    final db = await database;
    final results = await db.query('categories');
    return results
        .map((e) => jsonDecode(e['data'] as String) as Map<String, dynamic>)
        .toList();
  }

  // Offline Orders
  Future<int> saveOfflineOrder(Map<String, dynamic> orderData) async {
    final db = await database;
    final orderNumber =
        orderData['order_number'] ??
        'ORD${DateTime.now().millisecondsSinceEpoch}';
    return await db.insert('offline_orders', {
      'order_number': orderNumber,
      'data': jsonEncode(orderData),
      'is_synced': 0,
      'created_at': DateTime.now().toIso8601String(),
    });
  }

  Future<List<Map<String, dynamic>>> getUnsyncedOrders() async {
    final db = await database;
    final results = await db.query('offline_orders', where: 'is_synced = 0');
    return results
        .map(
          (e) => {
            'id': e['id'],
            'order_number': e['order_number'],
            'data': jsonDecode(e['data'] as String),
          },
        )
        .toList();
  }

  Future<void> markOrderSynced(int id) async {
    final db = await database;
    await db.update(
      'offline_orders',
      {'is_synced': 1},
      where: 'id = ?',
      whereArgs: [id],
    );
  }

  // Offline Attendance
  Future<int> saveOfflineAttendance(int employeeId, String mode) async {
    final db = await database;
    return await db.insert('offline_attendance', {
      'employee_id': employeeId,
      'mode': mode,
      'timestamp': DateTime.now().toIso8601String(),
      'is_synced': 0,
    });
  }

  Future<List<Map<String, dynamic>>> getUnsyncedAttendance() async {
    final db = await database;
    return await db.query('offline_attendance', where: 'is_synced = 0');
  }

  Future<void> markAttendanceSynced(int id) async {
    final db = await database;
    await db.update(
      'offline_attendance',
      {'is_synced': 1},
      where: 'id = ?',
      whereArgs: [id],
    );
  }

  // Employees
  Future<void> cacheEmployees(List<Map<String, dynamic>> employees) async {
    final db = await database;
    await db.delete('employees');
    for (var emp in employees) {
      await db.insert('employees', {
        'id': emp['id'],
        'data': jsonEncode(emp),
        'updated_at': DateTime.now().toIso8601String(),
      });
    }
  }

  Future<List<Map<String, dynamic>>> getCachedEmployees() async {
    final db = await database;
    final results = await db.query('employees');
    return results
        .map((e) => jsonDecode(e['data'] as String) as Map<String, dynamic>)
        .toList();
  }
}
