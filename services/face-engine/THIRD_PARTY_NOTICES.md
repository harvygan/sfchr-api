# Face engine model and source notices

The engine uses the following pinned model and source releases. The model files
are fetched with SHA-256 verification by `fetch_models.py`; neither source images
nor employee templates are included here.

- MiniFASNet V2 and V1SE anti-spoof models, and RetinaFace detector assets:
  [Minivision Silent-Face-Anti-Spoofing](https://github.com/minivision-ai/Silent-Face-Anti-Spoofing),
  Apache-2.0. Source revision `b6d5f04ad78778917853b25c778acef6d5626d15`.
- YuNet face detection model:
  [OpenCV Zoo YuNet](https://github.com/opencv/opencv_zoo/tree/main/models/face_detection_yunet),
  MIT. Source revision `48b10fa505aeb51fbd127fc60a5c660040e823b7`.
- SFace face recognition model:
  [OpenCV Zoo SFace](https://github.com/opencv/opencv_zoo/tree/main/models/face_recognition_sface),
  Apache-2.0. Source revision `48b10fa505aeb51fbd127fc60a5c660040e823b7`.

Keep these upstream license files and notices with any distributed engine image.
The models are not certified for this organization's camera population; do not
enable employee attendance until the institution has completed its biometric
privacy approval and its own accuracy and presentation-attack validation.
