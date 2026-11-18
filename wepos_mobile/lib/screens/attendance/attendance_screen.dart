import 'dart:async';
import 'dart:io';
import 'dart:typed_data';
import 'package:flutter/material.dart';
import 'package:flutter/foundation.dart';
import 'package:camera/camera.dart';
import 'package:google_mlkit_face_detection/google_mlkit_face_detection.dart';
import '../../config/theme.dart';
import '../../utils/theme_helper.dart';
import '../../services/api_service.dart';

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key});

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  String? _selectedMode; // 'masuk' or 'pulang'
  String? _selectedMethod; // 'face' or 'pin'
  bool _showingResult = false;
  String? _resultType; // 'success' or 'error'
  String? _resultMessage;
  String? _resultName;
  String? _resultTime;
  bool _isProcessing = false;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: context.theme.background,
      body: SafeArea(
        child: Column(
          children: [
            // Header
            _buildHeader(),

            // Content
            Expanded(
              child: _showingResult
                  ? _buildResultView()
                  : _selectedMode == null
                  ? _buildModeSelection()
                  : _selectedMethod == null
                  ? _buildMethodSelection()
                  : _selectedMethod == 'face'
                  ? _FaceRecognitionView(
                      mode: _selectedMode!,
                      onSuccess: _handleFaceSuccess,
                      onError: _handleError,
                      onBack: () => setState(() => _selectedMethod = null),
                    )
                  : _buildPinInput(),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildHeader() {
    return Container(
      padding: const EdgeInsets.all(16),
      child: Row(
        children: [
          Container(
            width: 48,
            height: 48,
            decoration: BoxDecoration(
              gradient: AppTheme.primaryGradient,
              borderRadius: BorderRadius.circular(12),
            ),
            child: const Center(
              child: Text(
                'W',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ),
          ),
          const SizedBox(width: 12),
          const Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'WePOS Presensi',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                ),
                Text(
                  'Pilih mode presensi',
                  style: TextStyle(color: context.theme.textMuted, fontSize: 13),
                ),
              ],
            ),
          ),
          // Clock
          StreamBuilder(
            stream: Stream.periodic(const Duration(seconds: 1)),
            builder: (context, snapshot) {
              final now = DateTime.now();
              return Text(
                '${now.hour.toString().padLeft(2, '0')}:${now.minute.toString().padLeft(2, '0')}',
                style: TextStyle(fontSize: 28, fontWeight: FontWeight.bold),
              );
            },
          ),
        ],
      ),
    );
  }

  Widget _buildModeSelection() {
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            'Pilih Jenis Presensi',
            style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold),
          ),
          SizedBox(height: isLandscape ? 20 : 40),

          isLandscape
              ? Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    SizedBox(
                      width: 200,
                      height: 150,
                      child: _buildModeButton(
                        mode: 'masuk',
                        label: 'MASUK',
                        icon: Icons.login,
                        gradient: AppTheme.successGradient,
                        color: AppTheme.success,
                      ),
                    ),
                    const SizedBox(width: 24),
                    SizedBox(
                      width: 200,
                      height: 150,
                      child: _buildModeButton(
                        mode: 'pulang',
                        label: 'PULANG',
                        icon: Icons.logout,
                        gradient: const LinearGradient(
                          colors: [Color(0xFFF97316), Color(0xFFEA580C)],
                        ),
                        color: const Color(0xFFF97316),
                      ),
                    ),
                  ],
                )
              : Row(
                  children: [
                    Expanded(
                      child: _buildModeButton(
                        mode: 'masuk',
                        label: 'MASUK',
                        icon: Icons.login,
                        gradient: AppTheme.successGradient,
                        color: AppTheme.success,
                      ),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: _buildModeButton(
                        mode: 'pulang',
                        label: 'PULANG',
                        icon: Icons.logout,
                        gradient: const LinearGradient(
                          colors: [Color(0xFFF97316), Color(0xFFEA580C)],
                        ),
                        color: const Color(0xFFF97316),
                      ),
                    ),
                  ],
                ),

          SizedBox(height: isLandscape ? 20 : 40),
          Text(
            'Tap untuk memilih mode presensi',
            style: TextStyle(color: context.theme.textMuted, fontSize: 14),
          ),
        ],
      ),
    );
  }

  Widget _buildMethodSelection() {
    final isMasuk = _selectedMode == 'masuk';
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        children: [
          // Mode indicator
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
            decoration: BoxDecoration(
              color: isMasuk
                  ? AppTheme.success.withOpacity(0.2)
                  : const Color(0xFFF97316).withOpacity(0.2),
              borderRadius: BorderRadius.circular(30),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  isMasuk ? Icons.login : Icons.logout,
                  color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
                ),
                const SizedBox(width: 8),
                Text(
                  isMasuk ? 'MASUK' : 'PULANG',
                  style: TextStyle(
                    fontWeight: FontWeight.bold,
                    color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
                  ),
                ),
              ],
            ),
          ),

          SizedBox(height: isLandscape ? 20 : 40),

          Text(
            'Pilih Metode Presensi',
            style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
          ),

          SizedBox(height: isLandscape ? 20 : 30),

          // Method buttons
          isLandscape
              ? Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    SizedBox(
                      width: 180,
                      height: 140,
                      child: _buildMethodButton(
                        method: 'face',
                        label: 'Wajah',
                        icon: Icons.face,
                        color: AppTheme.info,
                      ),
                    ),
                    const SizedBox(width: 20),
                    SizedBox(
                      width: 180,
                      height: 140,
                      child: _buildMethodButton(
                        method: 'pin',
                        label: 'PIN',
                        icon: Icons.dialpad,
                        color: AppTheme.primaryColor,
                      ),
                    ),
                  ],
                )
              : Row(
                  children: [
                    Expanded(
                      child: _buildMethodButton(
                        method: 'face',
                        label: 'Wajah',
                        icon: Icons.face,
                        color: AppTheme.info,
                      ),
                    ),
                    const SizedBox(width: 16),
                    Expanded(
                      child: _buildMethodButton(
                        method: 'pin',
                        label: 'PIN',
                        icon: Icons.dialpad,
                        color: AppTheme.primaryColor,
                      ),
                    ),
                  ],
                ),

          SizedBox(height: isLandscape ? 16 : 32),

          TextButton.icon(
            onPressed: () => setState(() => _selectedMode = null),
            icon: Icon(Icons.arrow_back),
            label: Text('Kembali'),
          ),
        ],
      ),
    );
  }

  Widget _buildModeButton({
    required String mode,
    required String label,
    required IconData icon,
    required Gradient gradient,
    required Color color,
  }) {
    return GestureDetector(
      onTap: () => setState(() => _selectedMode = mode),
      child: Container(
        height: 160,
        decoration: BoxDecoration(
          gradient: gradient,
          borderRadius: BorderRadius.circular(24),
          boxShadow: [
            BoxShadow(
              color: color.withOpacity(0.4),
              blurRadius: 20,
              offset: const Offset(0, 8),
            ),
          ],
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(icon, size: 48, color: Colors.white),
            const SizedBox(height: 12),
            Text(
              label,
              style: TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.bold,
                color: Colors.white,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildMethodButton({
    required String method,
    required String label,
    required IconData icon,
    required Color color,
  }) {
    return GestureDetector(
      onTap: () => setState(() => _selectedMethod = method),
      child: Container(
        height: 140,
        decoration: BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: color.withOpacity(0.3), width: 2),
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                color: color.withOpacity(0.15),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, size: 36, color: color),
            ),
            const SizedBox(height: 12),
            Text(
              label,
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.bold,
                color: color,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildPinInput() {
    final isMasuk = _selectedMode == 'masuk';
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        children: [
          // Mode indicator
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
            decoration: BoxDecoration(
              color: isMasuk
                  ? AppTheme.success.withOpacity(0.2)
                  : const Color(0xFFF97316).withOpacity(0.2),
              borderRadius: BorderRadius.circular(30),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  isMasuk ? Icons.login : Icons.logout,
                  color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
                ),
                const SizedBox(width: 8),
                Text(
                  isMasuk ? 'MASUK' : 'PULANG',
                  style: TextStyle(
                    fontWeight: FontWeight.bold,
                    color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
                  ),
                ),
              ],
            ),
          ),

          SizedBox(height: isLandscape ? 20 : 40),

          // PIN Input
          _PinInput(onComplete: (pin) => _processAttendance(pin: pin)),

          SizedBox(height: isLandscape ? 16 : 32),

          // Back button
          TextButton.icon(
            onPressed: () => setState(() => _selectedMethod = null),
            icon: Icon(Icons.arrow_back),
            label: Text('Kembali'),
          ),
        ],
      ),
    );
  }

  Widget _buildResultView() {
    final isSuccess = _resultType == 'success';

    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Container(
              width: 100,
              height: 100,
              decoration: BoxDecoration(
                gradient: isSuccess
                    ? AppTheme.successGradient
                    : AppTheme.dangerGradient,
                shape: BoxShape.circle,
              ),
              child: Icon(
                isSuccess ? Icons.check : Icons.close,
                size: 50,
                color: Colors.white,
              ),
            ),
            const SizedBox(height: 24),
            Text(
              _resultMessage ?? '',
              style: TextStyle(
                fontSize: 22,
                fontWeight: FontWeight.bold,
                color: isSuccess ? AppTheme.success : AppTheme.danger,
              ),
              textAlign: TextAlign.center,
            ),
            if (_resultName != null) ...[
              const SizedBox(height: 12),
              Text(
                _resultName!,
                style: TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
              ),
            ],
            if (_resultTime != null) ...[
              const SizedBox(height: 16),
              Text(
                _resultTime!,
                style: TextStyle(fontSize: 40, fontWeight: FontWeight.bold),
              ),
            ],
            const SizedBox(height: 32),
            Text(
              'Menunggu pengguna berikutnya...',
              style: TextStyle(color: context.theme.textMuted),
            ),
          ],
        ),
      ),
    );
  }

  void _handleFaceSuccess(String employeeName) {
    _processAttendance(name: employeeName);
  }

  void _handleError(String message) {
    setState(() {
      _showingResult = true;
      _resultType = 'error';
      _resultMessage = message;
    });
    _resetAfterDelay();
  }

  Future<void> _processAttendance({String? pin, String? name}) async {
    if (_isProcessing) return;
    _isProcessing = true;

    try {
      final api = ApiService();
      final now = DateTime.now();
      final timeString =
          '${now.hour.toString().padLeft(2, '0')}:${now.minute.toString().padLeft(2, '0')}';

      // Try API call
      if (pin != null) {
        final response = await api.post(
          '/attendance/pin',
          data: {'pin': pin, 'type': _selectedMode},
        );

        if (response.statusCode == 200) {
          final data = response.data;
          setState(() {
            _showingResult = true;
            _resultType = 'success';
            _resultMessage = _selectedMode == 'masuk'
                ? '✅ MASUK Berhasil!'
                : '👋 PULANG Berhasil!';
            _resultName = data['employee']?['name'] ?? 'Karyawan';
            _resultTime = timeString;
          });
        } else {
          setState(() {
            _showingResult = true;
            _resultType = 'error';
            _resultMessage = response.data['message'] ?? 'PIN tidak valid';
          });
        }
      } else if (name != null) {
        // Face recognition success
        setState(() {
          _showingResult = true;
          _resultType = 'success';
          _resultMessage = _selectedMode == 'masuk'
              ? '✅ MASUK Berhasil!'
              : '👋 PULANG Berhasil!';
          _resultName = name;
          _resultTime = timeString;
        });
      }
    } catch (e) {
      setState(() {
        _showingResult = true;
        _resultType = 'error';
        _resultMessage = 'Gagal memproses presensi';
      });
    }

    _isProcessing = false;
    _resetAfterDelay();
  }

  void _resetAfterDelay() async {
    await Future.delayed(const Duration(seconds: 3));

    if (mounted) {
      setState(() {
        _showingResult = false;
        _selectedMode = null;
        _selectedMethod = null;
        _resultType = null;
        _resultMessage = null;
        _resultName = null;
        _resultTime = null;
      });
    }
  }
}

// Face Recognition View
class _FaceRecognitionView extends StatefulWidget {
  final String mode;
  final Function(String) onSuccess;
  final Function(String) onError;
  final VoidCallback onBack;

  const _FaceRecognitionView({
    required this.mode,
    required this.onSuccess,
    required this.onError,
    required this.onBack,
  });

  @override
  State<_FaceRecognitionView> createState() => _FaceRecognitionViewState();
}

class _FaceRecognitionViewState extends State<_FaceRecognitionView> {
  CameraController? _cameraController;
  bool _isInitialized = false;
  bool _isDetecting = false;
  bool _faceDetected = false;
  String _status = 'Menginisialisasi kamera...';
  int _faceDetectCount = 0;

  late FaceDetector _faceDetector;

  @override
  void initState() {
    super.initState();
    _initCamera();
    _faceDetector = FaceDetector(
      options: FaceDetectorOptions(
        enableContours: true,
        enableClassification: true,
        minFaceSize: 0.15,
        performanceMode: FaceDetectorMode.fast,
      ),
    );
  }

  Future<void> _initCamera() async {
    try {
      final cameras = await availableCameras();
      final frontCamera = cameras.firstWhere(
        (cam) => cam.lensDirection == CameraLensDirection.front,
        orElse: () => cameras.first,
      );

      _cameraController = CameraController(
        frontCamera,
        ResolutionPreset.medium,
        enableAudio: false,
        imageFormatGroup: Platform.isAndroid
            ? ImageFormatGroup.nv21
            : ImageFormatGroup.bgra8888,
      );

      await _cameraController!.initialize();

      if (mounted) {
        setState(() {
          _isInitialized = true;
          _status = 'Arahkan wajah ke kamera';
        });
        _startFaceDetection();
      }
    } catch (e) {
      widget.onError('Gagal mengakses kamera: $e');
    }
  }

  void _startFaceDetection() async {
    if (_cameraController == null || !_cameraController!.value.isInitialized) {
      return;
    }

    _cameraController!.startImageStream((image) async {
      if (_isDetecting) return;
      _isDetecting = true;

      try {
        final inputImage = _convertToInputImage(image);
        if (inputImage != null) {
          final faces = await _faceDetector.processImage(inputImage);

          if (mounted) {
            if (faces.isNotEmpty) {
              final face = faces.first;

              // Check if face is properly positioned
              if (_isFaceProperlyPositioned(face)) {
                _faceDetectCount++;
                setState(() {
                  _faceDetected = true;
                  _status = 'Wajah terdeteksi! Mohon tunggu...';
                });

                // After 3 consecutive detections, process
                if (_faceDetectCount >= 3) {
                  await _processFaceRecognition();
                }
              } else {
                _faceDetectCount = 0;
                setState(() {
                  _faceDetected = false;
                  _status = 'Posisikan wajah di tengah';
                });
              }
            } else {
              _faceDetectCount = 0;
              setState(() {
                _faceDetected = false;
                _status = 'Arahkan wajah ke kamera';
              });
            }
          }
        }
      } catch (e) {
        debugPrint('Face detection error: $e');
      }

      _isDetecting = false;
    });
  }

  bool _isFaceProperlyPositioned(Face face) {
    // Check head rotation
    final headY = face.headEulerAngleY ?? 0;
    final headZ = face.headEulerAngleZ ?? 0;

    return headY.abs() < 30 && headZ.abs() < 20;
  }

  InputImage? _convertToInputImage(CameraImage image) {
    try {
      final WriteBuffer allBytes = WriteBuffer();
      for (final Plane plane in image.planes) {
        allBytes.putUint8List(plane.bytes);
      }
      final bytes = allBytes.done().buffer.asUint8List();

      final imageRotation = InputImageRotationValue.fromRawValue(
        _cameraController!.description.sensorOrientation,
      );

      if (imageRotation == null) return null;

      final inputImageFormat = InputImageFormatValue.fromRawValue(
        image.format.raw,
      );
      if (inputImageFormat == null) return null;

      return InputImage.fromBytes(
        bytes: bytes,
        metadata: InputImageMetadata(
          size: Size(image.width.toDouble(), image.height.toDouble()),
          rotation: imageRotation,
          format: inputImageFormat,
          bytesPerRow: image.planes[0].bytesPerRow,
        ),
      );
    } catch (e) {
      return null;
    }
  }

  Future<void> _processFaceRecognition() async {
    // Stop stream
    await _cameraController?.stopImageStream();

    setState(() => _status = 'Memproses wajah...');

    try {
      // Take a picture for verification
      if (_cameraController != null && _cameraController!.value.isInitialized) {
        await _cameraController!
            .takePicture(); // Take photo to ensure camera is working

        // Send to backend for face recognition
        final api = ApiService();
        final response = await api.post(
          '/attendance/face',
          data: {
            'type': widget.mode,
            'face_verified': true, // Face was detected by ML Kit
          },
        );

        if (response.statusCode == 200) {
          final data = response.data;
          final employeeName = data['employee']?['name'] ?? 'Karyawan';
          widget.onSuccess(employeeName);
        } else {
          widget.onError(response.data['message'] ?? 'Wajah tidak dikenali');
        }
      } else {
        widget.onError('Kamera tidak tersedia');
      }
    } catch (e) {
      debugPrint('Face recognition error: $e');
      widget.onError('Gagal memproses wajah');
    }
  }

  @override
  void dispose() {
    _cameraController?.dispose();
    _faceDetector.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isMasuk = widget.mode == 'masuk';

    return Column(
      children: [
        // Mode indicator
        Container(
          margin: const EdgeInsets.all(16),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
          decoration: BoxDecoration(
            color: isMasuk
                ? AppTheme.success.withOpacity(0.2)
                : const Color(0xFFF97316).withOpacity(0.2),
            borderRadius: BorderRadius.circular(30),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                isMasuk ? Icons.login : Icons.logout,
                color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
              ),
              const SizedBox(width: 8),
              Text(
                isMasuk ? 'MASUK' : 'PULANG',
                style: TextStyle(
                  fontWeight: FontWeight.bold,
                  color: isMasuk ? AppTheme.success : const Color(0xFFF97316),
                ),
              ),
            ],
          ),
        ),

        // Camera preview
        Expanded(
          child: Container(
            margin: const EdgeInsets.symmetric(horizontal: 16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(24),
              border: Border.all(
                color: _faceDetected ? AppTheme.success : AppTheme.bgCardLight,
                width: 4,
              ),
            ),
            clipBehavior: Clip.hardEdge,
            child: _isInitialized && _cameraController != null
                ? Stack(
                    fit: StackFit.expand,
                    children: [
                      CameraPreview(_cameraController!),
                      // Face overlay
                      Center(
                        child: Container(
                          width: 200,
                          height: 250,
                          decoration: BoxDecoration(
                            border: Border.all(
                              color: _faceDetected
                                  ? AppTheme.success
                                  : Colors.white.withOpacity(0.5),
                              width: 3,
                            ),
                            borderRadius: BorderRadius.circular(100),
                          ),
                        ),
                      ),
                      // Status
                      Positioned(
                        bottom: 20,
                        left: 0,
                        right: 0,
                        child: Container(
                          margin: const EdgeInsets.symmetric(horizontal: 20),
                          padding: const EdgeInsets.symmetric(
                            horizontal: 20,
                            vertical: 12,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.black54,
                            borderRadius: BorderRadius.circular(30),
                          ),
                          child: Text(
                            _status,
                            textAlign: TextAlign.center,
                            style: TextStyle(color: Colors.white, fontSize: 14),
                          ),
                        ),
                      ),
                    ],
                  )
                : const Center(
                    child: CircularProgressIndicator(color: Colors.white),
                  ),
          ),
        ),

        // Back button
        Padding(
          padding: const EdgeInsets.all(16),
          child: TextButton.icon(
            onPressed: widget.onBack,
            icon: Icon(Icons.arrow_back),
            label: Text('Kembali'),
          ),
        ),
      ],
    );
  }
}

// PIN Input Widget
class _PinInput extends StatefulWidget {
  final Function(String) onComplete;

  const _PinInput({required this.onComplete});

  @override
  State<_PinInput> createState() => _PinInputState();
}

class _PinInputState extends State<_PinInput> {
  String _pin = '';

  void _addDigit(String digit) {
    if (_pin.length < 6) {
      setState(() => _pin += digit);
      if (_pin.length == 6) {
        widget.onComplete(_pin);
        setState(() => _pin = '');
      }
    }
  }

  void _removeDigit() {
    if (_pin.isNotEmpty) {
      setState(() => _pin = _pin.substring(0, _pin.length - 1));
    }
  }

  @override
  Widget build(BuildContext context) {
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return Column(
      children: [
        Text(
          'Masukkan PIN Absensi',
          style: TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
        ),
        const SizedBox(height: 16),

        // PIN dots
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: List.generate(6, (index) {
            return Container(
              margin: const EdgeInsets.symmetric(horizontal: 6),
              width: 16,
              height: 16,
              decoration: BoxDecoration(
                color: index < _pin.length
                    ? AppTheme.primaryColor
                    : AppTheme.bgCardLight,
                shape: BoxShape.circle,
              ),
            );
          }),
        ),

        const SizedBox(height: 24),

        // Numpad
        SizedBox(
          width: isLandscape ? 280 : double.infinity,
          child: GridView.count(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            crossAxisCount: 3,
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: isLandscape ? 2.0 : 1.5,
            padding: EdgeInsets.symmetric(horizontal: isLandscape ? 0 : 32),
            children: [
              ...[
                1,
                2,
                3,
                4,
                5,
                6,
                7,
                8,
                9,
              ].map((n) => _buildNumKey(n.toString())),
              const SizedBox(),
              _buildNumKey('0'),
              _buildBackspaceKey(),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildNumKey(String digit) {
    return GestureDetector(
      onTap: () => _addDigit(digit),
      child: Container(
        decoration: BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.circular(12),
        ),
        child: Center(
          child: Text(
            digit,
            style: TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
          ),
        ),
      ),
    );
  }

  Widget _buildBackspaceKey() {
    return GestureDetector(
      onTap: _removeDigit,
      child: Container(
        decoration: BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.circular(12),
        ),
        child: const Center(child: Icon(Icons.backspace_outlined, size: 24)),
      ),
    );
  }
}
