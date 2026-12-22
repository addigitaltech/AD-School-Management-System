# Recording sheets (Excel and PDF)

On every subject score sheet (Portal, Results, then a subject), the **Recording sheets** panel lets a teacher:

1. **Download Excel sheet**: a workbook listing every active student in the class, with the school name, class, subject, term and a
   sheet code. Only the yellow cells (CA 1, CA 2, CA 3, Exam, and Subject offered Yes/No) can be edited. Score cells reject numbers above
   the maximum, and published lines are locked.
2. **Download printable PDF**: an A4 landscape sheet with blank boxes for handwriting and signature lines for the subject teacher,
   class teacher and proprietor.
3. **Upload the completed Excel sheet**: the file is read and **every row is checked before anything is saved**. If any row has a
   problem (unknown Student ID, a score that is not a number, a score above the maximum), nothing is saved and the problems are listed.

## Rules the upload follows
- It uses the same saving rules as the on-screen sheet: a teacher may upload only for a class and subject assigned to them, and only for the
  current term. Results administrators can correct any term.
- Saved scores stay **pending** until a results administrator publishes them. Published lines are never changed by an upload.
- Blank score lines are ignored, so they never create rows of zeros.
- The sheet code ties a file to one class, arm, subject and term. A sheet from a different class or term is refused.
- Accepted files are `.xlsx` up to 2 MB. Macro-enabled and password-protected workbooks are refused. Formulas are never run.
- Each upload is recorded in the audit log (who, which file name, how many lines were saved).

## Limits
- Only the first worksheet is read, and only Excel (`.xlsx`) files are accepted for upload. Scanned or photographed paper sheets cannot be uploaded.
- Sheet protection has no password: it prevents accidents, not determined edits. The upload still validates every value.
- The Excel files are produced by built-in code rather than a spreadsheet library, so very unusual Excel features are not supported.
  If a workbook fails to open in a particular Excel version, report it with the Excel version.
