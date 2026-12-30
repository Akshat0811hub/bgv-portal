<?php

return [
    'Aadhaar Card' => [
        '_self' => [
            ['name' => 'aadhaar_number', 'label' => 'Aadhaar Number'],
            ['name' => '_file',          'label' => 'Upload Aadhaar Card Document', 'type' => 'file'],
        ],
    ],

    'PAN Card' => [
        '_self' => [
            ['name' => 'pan_number',     'label' => 'PAN Number'],
            ['name' => '_file',          'label' => 'Upload PAN Card Document', 'type' => 'file'],
        ],
    ],

    'Address Verification' => [
        '_self' => [
            ['name' => 'verificationMode', 'label' => 'Verification Mode', 'type' => 'radio',
             'options' => ['Digital verification', 'Physical verification']],
        ],
        'Current Address' => [
            ['name' => 'line1',               'label' => 'Address Line 1'],
            ['name' => 'line2',               'label' => 'Address Line 2'],
            ['name' => 'city',                'label' => 'City'],
            ['name' => 'state',               'label' => 'State'],
            ['name' => 'pincode',             'label' => 'Pincode'],
            ['name' => '_file_current',       'label' => 'Upload Current Address Proof', 'type' => 'file'],
        ],
        'Permanent Address' => [
            ['name' => 'line1',               'label' => 'Address Line 1'],
            ['name' => 'line2',               'label' => 'Address Line 2'],
            ['name' => 'city',                'label' => 'City'],
            ['name' => 'state',               'label' => 'State'],
            ['name' => 'pincode',             'label' => 'Pincode'],
            ['name' => '_file_permanent',     'label' => 'Upload Permanent Address Proof', 'type' => 'file'],
        ],
    ],

    'Employment Verification 1' => [
        '_self' => [
            ['name' => 'organization',        'label' => 'Organization Name'],
            ['name' => 'designation',         'label' => 'Designation'],
            ['name' => 'tenure',              'label' => 'Tenure'],
            ['name' => '_file',               'label' => 'Upload Employment 1 Proof', 'type' => 'file'],
        ],
    ],

    'Employment Verification 2' => [
        '_self' => [
            ['name' => 'organization',        'label' => 'Organization Name'],
            ['name' => 'designation',         'label' => 'Designation'],
            ['name' => 'tenure',              'label' => 'Tenure'],
            ['name' => '_file',               'label' => 'Upload Employment 2 Proof', 'type' => 'file'],
        ],
    ],

    'Education Verification 1' => [
        '_self' => [
            ['name' => 'university',          'label' => 'University / Board / Institution'],
            ['name' => 'degree',              'label' => 'Degree / Course'],
            ['name' => 'year',                'label' => 'Year of Passing'],
            ['name' => '_file',               'label' => 'Upload Certificate / Transcript', 'type' => 'file'],
        ],
    ],

    'Education Verification 2' => [
        '_self' => [
            ['name' => 'university',          'label' => 'University / Board / Institution'],
            ['name' => 'degree',              'label' => 'Degree / Course'],
            ['name' => 'year',                'label' => 'Year of Passing'],
            ['name' => '_file',               'label' => 'Upload Certificate / Transcript', 'type' => 'file'],
        ],
    ],

    'Education Verification 3' => [
        '_self' => [
            ['name' => 'university',          'label' => 'University / Board / Institution'],
            ['name' => 'degree',              'label' => 'Degree / Course'],
            ['name' => 'year',                'label' => 'Year of Passing'],
            ['name' => '_file',               'label' => 'Upload Certificate / Transcript', 'type' => 'file'],
        ],
    ],

    'Education Verification 4' => [
        '_self' => [
            ['name' => 'university',          'label' => 'University / Board / Institution'],
            ['name' => 'degree',              'label' => 'Degree / Course'],
            ['name' => 'year',                'label' => 'Year of Passing'],
            ['name' => '_file',               'label' => 'Upload Certificate / Transcript', 'type' => 'file'],
        ],
    ],

    'Court Record Check' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'fatherName',          'label' => "Father's Name"],
            ['name' => 'address',             'label' => 'Address'],
            ['name' => 'dob',                 'label' => 'Date of Birth', 'type' => 'date'],
        ],
    ],

    'Police Verification' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'fatherName',          'label' => "Father's Name"],
            ['name' => 'address',             'label' => 'Address'],
            ['name' => 'dob',                 'label' => 'Date of Birth', 'type' => 'date'],
        ],
    ],

    'Reference 1' => [
        '_self' => [
            ['name' => 'refName',             'label' => 'Referee Name'],
            ['name' => 'refDesignation',      'label' => 'Referee Designation / Relation'],
            ['name' => 'refPhone',            'label' => 'Referee Contact Number'],
            ['name' => 'refEmail',            'label' => 'Referee Email'],
        ],
    ],

    'Reference 2' => [
        '_self' => [
            ['name' => 'refName',             'label' => 'Referee Name'],
            ['name' => 'refDesignation',      'label' => 'Referee Designation / Relation'],
            ['name' => 'refPhone',            'label' => 'Referee Contact Number'],
            ['name' => 'refEmail',            'label' => 'Referee Email'],
        ],
    ],

    'Global Database' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'address',             'label' => 'Address'],
            ['name' => '_file',               'label' => 'Upload Supporting Document', 'type' => 'file'],
        ],
    ],

    'Gap Analysis' => [
        '_self' => [
            ['name' => 'from',                'label' => 'From (MM/YYYY)'],
            ['name' => 'to',                  'label' => 'To (MM/YYYY)'],
            ['name' => 'gapType',             'label' => 'Gap Type', 'type' => 'radio',
             'options' => ['Edu to Edu', 'Emp to Emp', 'Edu to Emp']],
            ['name' => 'reason',              'label' => 'Reason'],
        ],
    ],

    'Credit History Check' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'address',             'label' => 'Address'],
            ['name' => 'dob',                 'label' => 'Date of Birth', 'type' => 'date'],
            ['name' => '_file',               'label' => 'Upload Credit Report', 'type' => 'file'],
        ],
    ],

    'UAN' => [
        '_self' => [
            ['name' => 'uan',                 'label' => 'UAN Number or Aadhaar'],
            ['name' => '_file',               'label' => 'Upload UAN Proof', 'type' => 'file'],
        ],
    ],

    'Social Media Screening' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'handles',             'label' => 'Social Handles (comma separated)'],
        ],
    ],

    'Directorship Check' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'pan',                 'label' => 'PAN Number'],
            ['name' => 'aadhaar',             'label' => 'Aadhaar Number'],
            ['name' => 'dob',                 'label' => 'Date of Birth', 'type' => 'date'],
        ],
    ],

    'Drug Panel Tests' => [
        '_self' => [
            ['name' => 'candidateName',       'label' => 'Candidate Name'],
            ['name' => 'contactNumber',       'label' => 'Contact Number'],
            ['name' => 'panel',               'label' => 'Panel', 'type' => 'radio',
             'options' => ['5', '6', '7', '8', '9', '10', '11', '12']],
        ],
    ],

    'Vendor Verification' => [
        '_self' => [
            ['name' => 'vendorName',          'label' => 'Vendor / Company Name'],
            ['name' => 'gstin',               'label' => 'GSTIN / Registration Number'],
            ['name' => 'pan',                 'label' => 'Business PAN'],
            ['name' => 'address',             'label' => 'Office / Site Address'],
            ['name' => '_file',               'label' => 'Upload Vendor Documents', 'type' => 'file'],
        ],
    ],

    'Bank Verification' => [
        '_self' => [
            ['name' => 'accountHolderName',   'label' => 'Account Holder Name'],
            ['name' => 'accountNumber',       'label' => 'Bank Account Number'],
            ['name' => 'ifscCode',            'label' => 'IFSC Code'],
            ['name' => 'bankName',            'label' => 'Bank Name'],
            ['name' => '_file',               'label' => 'Upload Cancelled Cheque / Bank Proof', 'type' => 'file'],
        ],
    ],

    'Other Documents' => [
        '_self' => [
            ['name' => 'otherVerification',   'label' => 'Specify which verification is requested',
             'type' => 'text', 'placeholder' => 'e.g. Address only, Fingerprint verification'],
            ['name' => '_file',               'label' => 'Upload Documents', 'type' => 'file'],
        ],
    ],
];
